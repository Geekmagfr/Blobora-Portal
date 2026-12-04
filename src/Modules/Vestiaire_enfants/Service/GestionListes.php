<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Vestiaire_enfants\Domain\Listes;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\ValeurDepot;

/**
 * Listes administrées (catégories, tailles, âges, marques, couleurs, états d'usure) :
 * ajout par lot, renommage, ordre, masquage, suppression si inutilisée.
 */
final class GestionListes
{
    public const TYPE = 'vestiaire_enfants.valeur';

    public function __construct(
        private readonly ValeurDepot $valeurs,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * Ajoute plusieurs valeurs séparées par des virgules.
     *
     * @return array{ajoutees: list<string>, ignorees: list<string>}
     */
    public function ajouter(string $liste, string $saisie, ?string $grille, Utilisateur $auteur): array
    {
        $grille = self::grille($liste, $grille);
        $decoupe = Listes::separer($saisie);
        if (null !== $decoupe['trop_longue']) {
            throw new OperationRefusee('vestiaire_enfants.listes.erreurs.trop_longue', ['valeur' => mb_substr($decoupe['trop_longue'], 0, 30).'…', 'max' => Listes::LIBELLE_MAX]);
        }
        if ([] === $decoupe['valeurs']) {
            throw new OperationRefusee('vestiaire_enfants.listes.erreurs.vide');
        }

        return $this->connexion->transaction(function () use ($liste, $grille, $decoupe, $auteur): array {
            $existantes = array_flip($this->valeurs->clesExistantes($liste, Listes::portee($liste, $grille)));
            $resultat = ['ajoutees' => [], 'ignorees' => $decoupe['doublons']];
            foreach ($decoupe['valeurs'] as $valeur) {
                if (isset($existantes[Listes::cle($valeur)])) {
                    $resultat['ignorees'][] = $valeur;
                    continue;
                }
                $id = $this->valeurs->ajouter($liste, $valeur, $grille);
                $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $liste, 'nouvelle' => $valeur]);
                $resultat['ajoutees'][] = $valeur;
            }

            return $resultat;
        });
    }

    public function modifier(int $id, int $version, string $libelle, ?string $grille, bool $actif, Utilisateur $auteur): void
    {
        $avant = $this->valeurs->parId($id) ?? throw new OperationRefusee('vestiaire_enfants.listes.erreurs.introuvable');
        $libelle = trim(preg_replace('/\s+/u', ' ', $libelle) ?? '');
        if ('' === $libelle || mb_strlen($libelle) > Listes::LIBELLE_MAX) {
            throw new OperationRefusee('vestiaire_enfants.listes.erreurs.libelle', ['max' => Listes::LIBELLE_MAX]);
        }
        $grille = self::grille($avant['liste'], $grille ?? $avant['grille']);
        if ('taille' === $avant['liste'] && $grille !== $avant['grille'] && $this->valeurs->utilisations($id) > 0) {
            throw new OperationRefusee('vestiaire_enfants.listes.erreurs.grille_utilisee');
        }
        $this->connexion->transaction(function () use ($id, $version, $libelle, $grille, $actif, $avant, $auteur): void {
            try {
                $ok = $this->valeurs->modifier($id, $version, $libelle, $grille, $actif);
            } catch (\PDOException $e) {
                throw 1062 === (int) ($e->errorInfo[1] ?? 0) ? new OperationRefusee('vestiaire_enfants.listes.erreurs.doublon') : $e;
            }
            if (!$ok) {
                throw new OperationRefusee('vestiaire_enfants.erreurs.conflit');
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $id, $avant['liste'], ['libelle' => [$avant['libelle'], $libelle], 'grille' => [$avant['grille'], $grille], 'actif' => [$avant['actif'], $actif]]);
        });
    }

    public function deplacer(int $id, int $sens): void
    {
        $this->valeurs->deplacer($id, $sens);
    }

    public function supprimer(int $id, Utilisateur $auteur): void
    {
        $valeur = $this->valeurs->parId($id) ?? throw new OperationRefusee('vestiaire_enfants.listes.erreurs.introuvable');
        if ($this->valeurs->utilisations($id) > 0) {
            throw new OperationRefusee('vestiaire_enfants.listes.erreurs.utilisee');
        }
        $this->connexion->transaction(function () use ($id, $valeur, $auteur): void {
            $this->valeurs->supprimer($id);
            $this->journal->ecrire($auteur, self::TYPE, 'suppression', ['entite_id' => $id, 'entite_code' => $valeur['liste'], 'ancienne' => $valeur['libelle']]);
        });
    }

    /** Grille valide pour la liste (catégorie : vetements, pointures, aucune ; taille : vetements, pointures ; autres : aucune). */
    private static function grille(string $liste, ?string $grille): ?string
    {
        if (!Listes::type($liste)) {
            throw new OperationRefusee('vestiaire_enfants.listes.erreurs.liste');
        }

        return match ($liste) {
            'categorie' => \in_array($grille, Listes::GRILLES_CATEGORIE, true) ? $grille : 'vetements',
            'taille' => \in_array($grille, Listes::GRILLES, true) ? $grille : throw new OperationRefusee('vestiaire_enfants.listes.erreurs.grille'),
            default => null,
        };
    }
}
