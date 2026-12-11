<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Codes;
use Blobora\Core\Domain\Listes\Liste;
use Blobora\Core\Domain\Listes\ReferencesListesInterface;
use Blobora\Core\Domain\Listes\ValeurListe;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;

/**
 * Administration des listes de valeurs (SPECIFICATION.md §7.2, ACCEPTANCE_TESTS 5.4).
 *
 * - Ajouter, renommer, recolorer, réordonner, désactiver, réactiver une valeur.
 * - Une valeur système ne peut être ni désactivée, ni supprimée, ni fusionnée dans une autre.
 * - Une valeur utilisée ne peut être supprimée : seulement désactivée ou fusionnée.
 * - La fusion remplace toutes les références (déclarées par les modules), désactive
 *   la valeur fusionnée et la rattache à sa cible ; elle est journalisée.
 * - Chaque opération écrit son journal dans la même transaction.
 */
final class GestionListes
{
    public const TYPE = 'liste_valeur';

    /** @param list<ReferencesListesInterface> $references */
    public function __construct(
        private readonly ListeDepot $depot,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly array $references = [],
    ) {
    }

    /**
     * @param array<string, mixed> $saisie libelle, couleur
     *
     * @return array{0: ?int, 1: array<string, string>}
     */
    public function ajouter(Liste $liste, array $saisie, Utilisateur $auteur): array
    {
        [$libelle, $couleur, $erreurs] = $this->valider($liste, $saisie, 0);
        if ([] !== $erreurs) {
            return [null, $erreurs];
        }
        $id = $this->connexion->transaction(function () use ($liste, $libelle, $couleur, $auteur): int {
            $code = Codes::libre(Codes::depuisLibelle($libelle), fn (string $c): bool => $this->depot->codeExiste($liste->id, $c));
            $id = $this->depot->ajouter($liste->id, $code, $libelle, $couleur);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $liste->code.'/'.$code, 'nouvelle' => $libelle]);

            return $id;
        });

        return [$id, []];
    }

    /**
     * @param array<string, mixed> $saisie libelle, couleur, version
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee conflit de version
     */
    public function modifier(Liste $liste, ValeurListe $valeur, array $saisie, Utilisateur $auteur): array
    {
        [$libelle, $couleur, $erreurs] = $this->valider($liste, $saisie, $valeur->id);
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $this->connexion->transaction(function () use ($liste, $valeur, $version, $libelle, $couleur, $auteur): void {
            if (!$this->depot->modifier($valeur->id, $version, $libelle, $couleur)) {
                throw new OperationRefusee('core.listes.erreurs.conflit');
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $valeur->id, self::code($liste, $valeur), [
                'libelle' => [$valeur->libelle, $libelle],
                'couleur' => [$valeur->couleur, $couleur],
            ]);
        });

        return [];
    }

    /** @throws OperationRefusee */
    public function desactiver(Liste $liste, ValeurListe $valeur, Utilisateur $auteur): void
    {
        if ($valeur->systeme) {
            throw new OperationRefusee('core.listes.erreurs.systeme');
        }
        $this->changerActif($liste, $valeur, false, $auteur);
    }

    /** @throws OperationRefusee */
    public function reactiver(Liste $liste, ValeurListe $valeur, Utilisateur $auteur): void
    {
        if ($valeur->estFusionnee()) {
            throw new OperationRefusee('core.listes.erreurs.fusionnee');
        }
        $this->changerActif($liste, $valeur, true, $auteur);
    }

    /** Échange la valeur avec sa voisine (sens -1 : monter, +1 : descendre). */
    public function deplacer(Liste $liste, ValeurListe $valeur, int $sens, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($liste, $valeur, $sens, $auteur): void {
            $ids = array_map(static fn (ValeurListe $v): int => $v->id, $this->depot->valeurs($liste->id));
            $rang = array_search($valeur->id, $ids, true);
            $voisin = false === $rang ? -1 : $rang + ($sens < 0 ? -1 : 1);
            if (false === $rang || $voisin < 0 || $voisin >= \count($ids)) {
                return;
            }
            [$ids[$rang], $ids[$voisin]] = [$ids[$voisin], $ids[$rang]];
            $this->depot->reordonner($ids);
            $this->journal->ecrire($auteur, self::TYPE, 'reordonnancement', ['entite_id' => $valeur->id, 'entite_code' => self::code($liste, $valeur), 'champ' => 'ordre', 'ancienne' => (string) ($rang + 1), 'nouvelle' => (string) ($voisin + 1)]);
        });
    }

    /** @throws OperationRefusee valeur système, fournie par un module ou utilisée */
    public function supprimer(Liste $liste, ValeurListe $valeur, Utilisateur $auteur): void
    {
        if ($valeur->systeme) {
            throw new OperationRefusee('core.listes.erreurs.systeme');
        }
        if ($valeur->fournieParModule) {
            throw new OperationRefusee('core.listes.erreurs.fournie_par_module');
        }
        $this->connexion->transaction(function () use ($liste, $valeur, $auteur): void {
            if ($this->utilisations($valeur) > 0 || $this->estCibleDeFusion($liste, $valeur)) {
                throw new OperationRefusee('core.listes.erreurs.utilisee');
            }
            $this->depot->supprimer($valeur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'suppression', ['entite_id' => $valeur->id, 'entite_code' => self::code($liste, $valeur), 'ancienne' => $valeur->libelle]);
        });
    }

    /**
     * Fusionne $source dans $cible : toutes les références passent à la cible.
     *
     * @return int nombre de références remplacées
     *
     * @throws OperationRefusee
     */
    public function fusionner(Liste $liste, ValeurListe $source, ?ValeurListe $cible, Utilisateur $auteur): int
    {
        if (null === $cible || $cible->listeId !== $liste->id || $source->listeId !== $liste->id || $cible->id === $source->id) {
            throw new OperationRefusee('core.listes.erreurs.cible');
        }
        if ($source->systeme) {
            throw new OperationRefusee('core.listes.erreurs.systeme');
        }
        if (!$cible->actif) {
            throw new OperationRefusee('core.listes.erreurs.cible_inactive');
        }

        return $this->connexion->transaction(function () use ($liste, $source, $cible, $auteur): int {
            $remplacees = 0;
            foreach ($this->references as $reference) {
                $remplacees += $reference->remplacer($source->id, $cible->id);
            }
            $this->depot->marquerFusionnee($source->id, $cible->id);
            $this->journal->ecrire($auteur, self::TYPE, 'fusion', [
                'entite_id' => $source->id,
                'entite_code' => self::code($liste, $source),
                'ancienne' => $source->libelle,
                'nouvelle' => $cible->libelle,
                'contexte' => ['vers' => $cible->id, 'references' => $remplacees],
            ]);

            return $remplacees;
        });
    }

    public function utilisations(ValeurListe $valeur): int
    {
        $total = 0;
        foreach ($this->references as $reference) {
            $total += $reference->utilisations($valeur->id);
        }

        return $total;
    }

    private function estCibleDeFusion(Liste $liste, ValeurListe $valeur): bool
    {
        foreach ($this->depot->valeurs($liste->id) as $autre) {
            if ($autre->fusionneDansId === $valeur->id) {
                return true;
            }
        }

        return false;
    }

    private function changerActif(Liste $liste, ValeurListe $valeur, bool $actif, Utilisateur $auteur): void
    {
        if ($valeur->actif === $actif) {
            return;
        }
        $this->connexion->transaction(function () use ($liste, $valeur, $actif, $auteur): void {
            $this->depot->definirActif($valeur->id, $actif);
            $this->journal->ecrire($auteur, self::TYPE, $actif ? 'reactivation' : 'desactivation', ['entite_id' => $valeur->id, 'entite_code' => self::code($liste, $valeur)]);
        });
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: string, 1: ?string, 2: array<string, string>}
     */
    private function valider(Liste $liste, array $saisie, int $saufId): array
    {
        $erreurs = [];
        $libelle = trim((string) preg_replace('/\s+/u', ' ', \is_string($saisie['libelle'] ?? null) ? $saisie['libelle'] : ''));
        if ('' === $libelle || mb_strlen($libelle) > 100) {
            $erreurs['libelle'] = 'core.listes.erreurs.libelle';
        } elseif ($this->depot->libelleExiste($liste->id, $libelle, $saufId)) {
            $erreurs['libelle'] = 'core.listes.erreurs.libelle_pris';
        }
        $couleur = null;
        try {
            $couleur = Codes::couleur(\is_string($saisie['couleur'] ?? null) ? $saisie['couleur'] : '');
        } catch (\InvalidArgumentException) {
            $erreurs['couleur'] = 'core.listes.erreurs.couleur';
        }

        return [$libelle, $couleur, $erreurs];
    }

    private static function code(Liste $liste, ValeurListe $valeur): string
    {
        return $liste->code.'/'.$valeur->code;
    }
}
