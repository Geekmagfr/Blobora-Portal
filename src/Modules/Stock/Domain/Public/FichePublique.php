<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Public;

/**
 * Fiche publique d'un objet (SPECIFICATION.md §18, API.md) : construite à partir
 * d'une ligne qui ne contient déjà que des colonnes autorisées
 * (CataloguePublicDepot::COLONNES), puis réduite aux champs fixes marqués
 * « visible en public ». Un champ fixe non public est absent de la fiche ; un
 * champ public vide vaut null.
 *
 * Ne sont jamais publics, et ne figurent donc pas dans la liste blanche : tiers,
 * numéros de série et de marquage, prix d'achat, lieu, commentaire, dates,
 * interventions, légendes des photos.
 */
final class FichePublique
{
    /** Champs fixes déclarés dans `champs_definitions` (systeme = 1), dans l'ordre de la fiche. */
    public const CHAMPS_SYSTEME = ['designation', 'marque', 'modele', 'couleur', 'taille', 'etat', 'prix_vente_envisage'];

    /**
     * @param array<string, mixed> $ligne ligne de CataloguePublicDepot
     * @param array<string, bool> $systemesPublics code d'un champ fixe => visible en public
     * @param list<array{code: string, libelle: string, valeur: string}> $caracteristiques champs personnalisés publics, déjà mis en forme
     * @param list<array{url: string, miniature: string}> $photos
     *
     * @return array<string, mixed>
     */
    public static function construire(array $ligne, array $systemesPublics, array $caracteristiques, array $photos, string $url): array
    {
        $fiche = [
            'code' => (string) $ligne['code'],
            'url' => $url,
            'famille' => ['code' => (string) $ligne['famille_code'], 'libelle' => (string) $ligne['famille']],
            'categorie' => ['code' => (string) $ligne['categorie_code'], 'libelle' => (string) $ligne['categorie']],
            'destination' => ['code' => (string) $ligne['destination_code'], 'libelle' => (string) $ligne['destination']],
        ];
        foreach (self::CHAMPS_SYSTEME as $code) {
            if (true !== ($systemesPublics[$code] ?? false)) {
                continue;
            }
            $valeur = $ligne[$code] ?? null;
            $fiche[$code] = match (true) {
                null === $valeur || '' === $valeur => null,
                'prix_vente_envisage' === $code => number_format((float) $valeur, 2, '.', ''),
                default => (string) $valeur,
            };
        }
        $fiche['caracteristiques'] = $caracteristiques;
        $fiche['photos'] = $photos;

        return $fiche;
    }
}
