<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Domain;

/** Listes administrées du module et règles de l'ajout par lot (Garde-Robe, évolution du 14/11). */
final class Listes
{
    public const TYPES = ['categorie', 'taille', 'age', 'marque', 'couleur', 'etat'];

    /** Grilles de tailles. */
    public const GRILLES = ['vetements', 'pointures'];

    /** Grille proposée par une catégorie. */
    public const GRILLES_CATEGORIE = ['vetements', 'pointures', 'aucune'];

    public const LIBELLE_MAX = 80;

    public const LOT_MAX = 100;

    public static function type(string $type): bool
    {
        return \in_array($type, self::TYPES, true);
    }

    /** Portée d'unicité d'un libellé : la grille pour une taille, rien sinon. */
    public static function portee(string $type, ?string $grille): string
    {
        return 'taille' === $type ? (string) $grille : '';
    }

    /**
     * Découpe une saisie « 0-3 mois, 1-2 ans,2-3ans » : espaces normalisés, vides
     * ignorés, doublons retirés (sans tenir compte de la casse ni des accents),
     * ordre conservé.
     *
     * @return array{valeurs: list<string>, doublons: list<string>, trop_longue: ?string}
     */
    public static function separer(string $saisie): array
    {
        $valeurs = [];
        $vues = [];
        $doublons = [];
        foreach (explode(',', $saisie) as $morceau) {
            $valeur = trim(preg_replace('/\s+/u', ' ', $morceau) ?? '');
            if ('' === $valeur) {
                continue;
            }
            if (mb_strlen($valeur) > self::LIBELLE_MAX) {
                return ['valeurs' => [], 'doublons' => [], 'trop_longue' => $valeur];
            }
            $cle = self::cle($valeur);
            if (isset($vues[$cle])) {
                $doublons[] = $valeur;
                continue;
            }
            $vues[$cle] = true;
            $valeurs[] = $valeur;
        }

        return ['valeurs' => \array_slice($valeurs, 0, self::LOT_MAX), 'doublons' => $doublons, 'trop_longue' => null];
    }

    /** Clé de comparaison : minuscules, sans accents. */
    public static function cle(string $valeur): string
    {
        $sansAccents = class_exists(\Normalizer::class) ? (string) preg_replace('/\p{Mn}/u', '', (string) \Normalizer::normalize($valeur, \Normalizer::FORM_D)) : $valeur;

        return mb_strtolower(trim($sansAccents));
    }
}
