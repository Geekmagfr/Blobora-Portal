<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Core\Domain\Champ\DefinitionChamp;
use PortailAsso\Core\Domain\Champ\TypeChamp;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Service\ChampsPersonnalises;
use PortailAsso\Modules\Stock\Infrastructure\CategorieDepot;
use PortailAsso\Modules\Stock\Infrastructure\CibleChampsStock;
use PortailAsso\Modules\Stock\Infrastructure\CiblesChampsStock;
use PortailAsso\Modules\Stock\Infrastructure\FamilleDepot;
use PortailAsso\Modules\Stock\Infrastructure\FiltresChamps;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;

/**
 * Champs personnalisés des fiches du Stock (SPECIFICATION.md §7.1, §14) : ce que
 * les contrôleurs donnent aux gabarits pour la saisie, la consultation, les
 * filtres et l'export des objets et des articles.
 */
final class ChampsStock
{
    public function __construct(
        private readonly ChampsPersonnalises $champs,
        private readonly CiblesChampsStock $cibles,
        private readonly FamilleDepot $familles,
        private readonly CategorieDepot $categories,
        private readonly LieuDepot $lieux,
        private readonly TiersDepot $tiers,
    ) {
    }

    public function objets(): CibleChampsStock
    {
        return $this->cibles->objets();
    }

    public function articles(): CibleChampsStock
    {
        return $this->cibles->articles();
    }

    /** @return list<DefinitionChamp> champs actifs d'une famille d'objets, toutes catégories (le formulaire filtre selon la catégorie) */
    public function definitionsFamille(int $familleId): array
    {
        return $this->champs->pourFamille($this->objets(), $familleId);
    }

    /** @return list<DefinitionChamp> champs actifs des articles */
    public function definitionsArticles(): array
    {
        return $this->champs->pour($this->articles());
    }

    /**
     * Contexte du gabarit de saisie `composants/champs_perso_saisie.html.twig`.
     *
     * @param list<DefinitionChamp> $definitions
     * @param array<string, mixed> $valeurs valeurs enregistrées
     * @param mixed $saisie saisie renvoyée après une erreur (null sinon)
     *
     * @return array<string, mixed>
     */
    public function saisie(CibleChampsStock $cible, array $definitions, array $valeurs, mixed $saisie): array
    {
        $tiersActuels = [];
        $lieuxActuels = [];
        foreach ($definitions as $d) {
            $valeur = $valeurs[$d->code] ?? null;
            if (\is_int($valeur) && TypeChamp::Tiers === $d->type) {
                $tiersActuels[] = $valeur;
            } elseif (\is_int($valeur) && TypeChamp::Lieu === $d->type) {
                $lieuxActuels[] = $valeur;
            }
        }
        $avec = static fn (TypeChamp $t): bool => [] !== array_filter($definitions, static fn (DefinitionChamp $d): bool => $t === $d->type);
        $categories = [];
        foreach ($definitions as $d) {
            if (null !== $d->categorieId) {
                $categories[$d->categorieId] = $this->categories->parId($d->categorieId)->libelle ?? '';
            }
        }
        $options = [];
        if ($avec(TypeChamp::Tiers)) {
            $choix = $this->tiers->choix();
            foreach ($tiersActuels as $id) {
                if ([] === array_filter($choix, static fn (array $c): bool => $c['valeur'] === (string) $id)) {
                    $choix[] = ['valeur' => (string) $id, 'libelle' => $this->tiers->nomDe($id) ?? 'T-'.$id];
                }
            }
            $options['tiers'] = $choix;
        }
        if ($avec(TypeChamp::Lieu)) {
            $options['lieu'] = [];
            foreach ($this->lieux->tous() as $lieu) {
                if ($lieu->actif || \in_array($lieu->id, $lieuxActuels, true)) {
                    $options['lieu'][] = ['valeur' => (string) $lieu->id, 'libelle' => $lieu->nom];
                }
            }
        }

        return [
            'definitions' => $definitions,
            'valeurs' => $this->champs->pourFormulaire($definitions, $valeurs, $saisie),
            'categories' => $categories,
            'options' => $options,
        ];
    }

    /**
     * Caractéristiques à montrer sur une fiche.
     *
     * @param array<string, mixed> $valeurs
     *
     * @return list<array<string, mixed>>
     */
    public function consultation(CibleChampsStock $cible, ?int $familleId, ?int $categorieId, array $valeurs): array
    {
        return $this->champs->affichage($cible, $this->champs->pour($cible, $familleId, $categorieId), $valeurs);
    }

    /**
     * Filtres de liste sur les champs filtrables (de la famille choisie s'il y en a une).
     *
     * @return array{definitions: list<DefinitionChamp>, conditions: array{0: list<string>, 1: array<string, int|string|float>}, retenues: array<string, mixed>, requete: string}
     */
    public function filtres(CibleChampsStock $cible, ?string $familleCode, mixed $saisie, string $alias): array
    {
        $familleId = null === $familleCode || '' === $familleCode ? null : $this->familles->parCode($familleCode)?->id;
        $definitions = $this->champs->filtrables($cible, $familleId);
        [$conditions, $parametres, $retenues] = FiltresChamps::construire($cible, $definitions, $saisie, $alias);

        return ['definitions' => $definitions, 'conditions' => [$conditions, $parametres], 'retenues' => $retenues, 'requete' => FiltresChamps::requete($retenues)];
    }

    /** @return list<DefinitionChamp> champs actifs exportés */
    public function exportes(CibleChampsStock $cible): array
    {
        return $this->champs->actifs($cible);
    }

    /**
     * @param list<DefinitionChamp> $definitions
     *
     * @return list<string>
     */
    public function cellules(CibleChampsStock $cible, array $definitions, mixed $json): array
    {
        return $this->champs->export($cible, $definitions, ChampsPersonnalises::decoder($json));
    }
}
