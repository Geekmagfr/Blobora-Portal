<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Champ\CibleChampsInterface;
use PortailAsso\Core\Domain\Champ\DefinitionChamp;
use PortailAsso\Core\Domain\Champ\ReglesDefinition;
use PortailAsso\Core\Domain\Codes;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\ChampDepot;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;

/**
 * Administration des champs personnalisés (SPECIFICATION.md §7.1, ACCEPTANCE_TESTS
 * phase 14), réservée à l'administrateur.
 *
 * - Créer, modifier, réordonner, désactiver, réactiver ; supprimer seulement si
 *   aucune fiche ne porte de valeur (sinon : désactiver, les valeurs restent).
 * - Le type ne change plus dès qu'une valeur existe ; le code ne change jamais.
 * - Un champ système n'accepte que le changement de sa visibilité publique.
 * - Chaque opération est journalisée dans sa transaction ; l'index d'un champ
 *   filtrable est entretenu ensuite par la cible (instruction DDL, ADR 0018).
 */
final class GestionChamps
{
    public const TYPE = 'champ';

    /** @param array<string, CibleChampsInterface> $cibles */
    public function __construct(
        private readonly ChampDepot $depot,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly array $cibles,
    ) {
    }

    /** @return array<string, CibleChampsInterface> */
    public function cibles(): array
    {
        return $this->cibles;
    }

    public function cible(string $code): ?CibleChampsInterface
    {
        return $this->cibles[$code] ?? null;
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?int, 1: array<string, string>}
     */
    public function creer(CibleChampsInterface $cible, array $saisie, Utilisateur $auteur): array
    {
        [$donnees, $erreurs] = ReglesDefinition::valider($saisie, $cible->types(), $cible->portees(), $cible->publiable(), true);
        if (null !== $donnees && null !== $donnees['code'] && $this->depot->codeExiste($cible->code(), $donnees['code'])) {
            $erreurs['code'] = 'core.champs.erreurs.code_pris';
        }
        if (null === $donnees || [] !== $erreurs) {
            return [null, $erreurs];
        }
        $id = $this->connexion->transaction(function () use ($cible, $donnees, $auteur): int {
            $donnees['code'] ??= Codes::libre(Codes::depuisLibelle($donnees['libelle'], 40), fn (string $c): bool => $this->depot->codeExiste($cible->code(), $c), 40);
            $id = $this->depot->creer($cible->code(), $donnees);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', [
                'entite_id' => $id,
                'entite_code' => $cible->code().'/'.$donnees['code'],
                'nouvelle' => $donnees['libelle'],
                'contexte' => ['type' => $donnees['type']->value, 'portee' => $this->libellePortee($cible, $donnees['famille_id'], $donnees['categorie_id'])],
            ]);

            return $id;
        });
        $this->synchroniser($cible, $id);

        return [$id, []];
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee conflit de version, type verrouillé
     */
    public function modifier(CibleChampsInterface $cible, DefinitionChamp $champ, array $saisie, Utilisateur $auteur): array
    {
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        if ($champ->systeme) {
            $public = $cible->publiable() && \in_array($saisie['public'] ?? null, ['1', 'on'], true);
            $this->connexion->transaction(function () use ($champ, $version, $public, $auteur): void {
                if (!$this->depot->changerPublic($champ->id, $version, $public)) {
                    throw new OperationRefusee('core.champs.erreurs.conflit');
                }
                $this->journal->ecrireModifications($auteur, self::TYPE, $champ->id, $champ->cible.'/'.$champ->code, ['public' => [$champ->public, $public]]);
            });

            return [];
        }
        $nombre = $this->nombreValeurs($cible, $champ);
        $typeImpose = $nombre > 0 ? $champ->type : null;
        if (null !== $typeImpose && \is_string($saisie['type'] ?? null) && $saisie['type'] !== $champ->type->value) {
            return ['type' => 'core.champs.erreurs.type_verrouille'];
        }
        [$donnees, $erreurs] = ReglesDefinition::valider($saisie, $cible->types(), $cible->portees(), $cible->publiable(), false, $typeImpose);
        if (null === $donnees || [] !== $erreurs) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($cible, $champ, $version, $donnees, $auteur): void {
            // Revérifié dans la transaction : une valeur a pu être saisie entre-temps.
            if ($donnees['type'] !== $champ->type && $cible->nombreValeurs($champ->code) > 0) {
                throw new OperationRefusee('core.champs.erreurs.type_verrouille');
            }
            if (!$this->depot->modifier($champ->id, $version, $donnees)) {
                throw new OperationRefusee('core.champs.erreurs.conflit');
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $champ->id, $champ->cible.'/'.$champ->code, [
                'libelle' => [$champ->libelle, $donnees['libelle']],
                'aide' => [$champ->aide, $donnees['aide']],
                'type' => [$champ->type->value, $donnees['type']->value],
                'portee' => [$this->libellePortee($cible, $champ->familleId, $champ->categorieId), $this->libellePortee($cible, $donnees['famille_id'], $donnees['categorie_id'])],
                'valeurs' => [self::liste($champ->valeurs), self::liste($donnees['valeurs'])],
                'min' => [self::borne($champ->min), self::borne($donnees['min'])],
                'max' => [self::borne($champ->max), self::borne($donnees['max'])],
                'unite' => [$champ->unite, $donnees['unite']],
                'obligatoire' => [$champ->obligatoire, $donnees['obligatoire']],
                'filtrable' => [$champ->filtrable, $donnees['filtrable']],
                'public' => [$champ->public, $donnees['public']],
            ]);
        });
        if ($donnees['type'] !== $champ->type) {
            $cible->retirerIndex($champ->code);
        }
        $this->synchroniser($cible, $champ->id);

        return [];
    }

    /** @throws OperationRefusee champ système */
    public function desactiver(CibleChampsInterface $cible, DefinitionChamp $champ, Utilisateur $auteur): void
    {
        if ($champ->systeme) {
            throw new OperationRefusee('core.champs.erreurs.systeme');
        }
        $this->changerActif($cible, $champ, false, $auteur);
    }

    public function reactiver(CibleChampsInterface $cible, DefinitionChamp $champ, Utilisateur $auteur): void
    {
        $this->changerActif($cible, $champ, true, $auteur);
    }

    /** Échange le champ avec son voisin parmi les champs personnalisés de la cible (sens -1 : monter). */
    public function deplacer(CibleChampsInterface $cible, DefinitionChamp $champ, int $sens, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($cible, $champ, $sens, $auteur): void {
            $ids = array_map(static fn (DefinitionChamp $d): int => $d->id, $this->depot->personnalises($cible->code()));
            $rang = array_search($champ->id, $ids, true);
            $voisin = false === $rang ? -1 : $rang + ($sens < 0 ? -1 : 1);
            if (false === $rang || $voisin < 0 || $voisin >= \count($ids)) {
                return;
            }
            [$ids[$rang], $ids[$voisin]] = [$ids[$voisin], $ids[$rang]];
            $this->depot->reordonner($ids);
            $this->journal->ecrire($auteur, self::TYPE, 'reordonnancement', ['entite_id' => $champ->id, 'entite_code' => $champ->cible.'/'.$champ->code, 'champ' => 'ordre', 'ancienne' => (string) ($rang + 1), 'nouvelle' => (string) ($voisin + 1)]);
        });
    }

    /** @throws OperationRefusee champ système, ou des fiches portent une valeur */
    public function supprimer(CibleChampsInterface $cible, DefinitionChamp $champ, Utilisateur $auteur): void
    {
        if ($champ->systeme) {
            throw new OperationRefusee('core.champs.erreurs.systeme');
        }
        $this->connexion->transaction(function () use ($cible, $champ, $auteur): void {
            if ($cible->nombreValeurs($champ->code) > 0) {
                throw new OperationRefusee('core.champs.erreurs.valeurs_existantes');
            }
            $this->depot->supprimer($champ->id);
            $this->journal->ecrire($auteur, self::TYPE, 'suppression', ['entite_id' => $champ->id, 'entite_code' => $champ->cible.'/'.$champ->code, 'ancienne' => $champ->libelle]);
        });
        $cible->retirerIndex($champ->code);
    }

    /** Nombre de fiches qui portent une valeur ; mémorisé dans `nb_valeurs_cache`. */
    public function nombreValeurs(CibleChampsInterface $cible, DefinitionChamp $champ): int
    {
        if ($champ->systeme) {
            return 0;
        }
        $nombre = $cible->nombreValeurs($champ->code);
        if ($nombre !== $champ->nbValeurs) {
            $this->depot->noterNombreValeurs($champ->id, $nombre);
        }

        return $nombre;
    }

    /**
     * Recrée les index de tous les champs d'une cible (réparation, `stock:indexer-champs`).
     *
     * @return int nombre de champs filtrables
     */
    public function synchroniserTout(CibleChampsInterface $cible): int
    {
        $filtrables = 0;
        foreach ($this->depot->personnalises($cible->code()) as $champ) {
            $cible->synchroniserIndex($champ);
            $filtrables += (int) ($champ->filtrable && $champ->actif);
        }

        return $filtrables;
    }

    public function libellePortee(CibleChampsInterface $cible, ?int $familleId, ?int $categorieId): string
    {
        foreach ($cible->portees() as $portee) {
            if ($portee['famille_id'] === $familleId && $portee['categorie_id'] === $categorieId) {
                return $portee['libelle'];
            }
        }

        return null === $familleId ? '—' : '#'.$familleId.(null === $categorieId ? '' : '/'.$categorieId);
    }

    /** Clé de formulaire de la portée d'un champ. */
    public function clePortee(CibleChampsInterface $cible, DefinitionChamp $champ): string
    {
        foreach ($cible->portees() as $cle => $portee) {
            if ($portee['famille_id'] === $champ->familleId && $portee['categorie_id'] === $champ->categorieId) {
                return (string) $cle;
            }
        }

        return '';
    }

    private function changerActif(CibleChampsInterface $cible, DefinitionChamp $champ, bool $actif, Utilisateur $auteur): void
    {
        if ($champ->actif === $actif) {
            return;
        }
        $this->connexion->transaction(function () use ($champ, $actif, $auteur): void {
            $this->depot->changerActif($champ->id, $actif);
            $this->journal->ecrire($auteur, self::TYPE, $actif ? 'reactivation' : 'desactivation', ['entite_id' => $champ->id, 'entite_code' => $champ->cible.'/'.$champ->code, 'champ' => 'actif', 'ancienne' => $champ->actif, 'nouvelle' => $actif]);
        });
        $this->synchroniser($cible, $champ->id);
    }

    private function synchroniser(CibleChampsInterface $cible, int $id): void
    {
        $champ = $this->depot->parId($id);
        if (null !== $champ) {
            $cible->synchroniserIndex($champ);
        }
    }

    /** @param list<string> $valeurs */
    private static function liste(array $valeurs): ?string
    {
        return [] === $valeurs ? null : implode(' | ', $valeurs);
    }

    private static function borne(?float $borne): ?string
    {
        return null === $borne ? null : rtrim(rtrim(number_format($borne, 4, '.', ''), '0'), '.');
    }
}
