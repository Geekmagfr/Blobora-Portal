<?php

declare(strict_types=1);

namespace Blobora\Modules\Cloud\Domain;

/**
 * Galerie des widgets en mode démo (CLD-25) : présentation des widgets du Launcher.
 *
 * Décrit, pour chaque widget, sa catégorie (celles du sélecteur, CLD-23) et ses gestes,
 * dans l'ordre de la galerie. Les textes (nom, fonction, libellé des gestes) sont dans
 * `translations/fr/cloud.php` sous `cloud.galerie` ; les cycles de démo sont dans
 * `public/assets/js/cloud/demo-widgets.js`, qui déclare les mêmes types dans le même ordre
 * (vérifié par `CloudTest`).
 */
final class GalerieWidgets
{
    /** Catégories affichées, dans l'ordre du sélecteur de widgets. */
    public const CATEGORIES = ['vehicle', 'identity', 'audio', 'misc'];

    /** Gestes connus : code => nature (pictogramme et équivalent clavier). */
    public const GESTES = [
        'toucher_figer' => 'toucher',
        'toucher_logo' => 'toucher',
        'toucher_clip' => 'toucher',
        'toucher_stereo' => 'toucher',
        'double_choisir' => 'double',
        'double_deplacement' => 'double',
        'maintien_deplacer' => 'maintien',
        'glisser_tourner' => 'glisser',
    ];

    private const WIDGETS = [
        'speed' => ['vehicle', ['maintien_deplacer']],
        'rpm' => ['vehicle', ['maintien_deplacer']],
        'fuel' => ['vehicle', ['maintien_deplacer']],
        'temperature' => ['vehicle', ['maintien_deplacer']],
        'odometer' => ['vehicle', ['maintien_deplacer']],
        'trip' => ['vehicle', ['maintien_deplacer']],
        'vehicle' => ['identity', ['maintien_deplacer']],
        'brand' => ['identity', ['toucher_logo', 'maintien_deplacer']],
        'carModel' => ['identity', ['toucher_figer', 'double_deplacement', 'glisser_tourner']],
        'oel' => ['audio', ['toucher_clip', 'double_choisir', 'maintien_deplacer']],
        'vumeter' => ['audio', ['toucher_stereo', 'maintien_deplacer']],
    ];

    /**
     * Widgets de la galerie, dans l'ordre d'affichage.
     *
     * @return list<array{type: string, categorie: string, gestes: list<array{code: string, nature: string}>}>
     */
    public static function widgets(): array
    {
        $liste = [];
        foreach (self::WIDGETS as $type => [$categorie, $gestes]) {
            $liste[] = [
                'type' => $type,
                'categorie' => $categorie,
                'gestes' => array_map(static fn (string $code): array => ['code' => $code, 'nature' => self::GESTES[$code]], $gestes),
            ];
        }

        return $liste;
    }

    /**
     * Catégories non vides, avec leur nombre de widgets, dans l'ordre du sélecteur.
     *
     * @return array<string, int>
     */
    public static function categories(): array
    {
        $comptes = array_fill_keys(self::CATEGORIES, 0);
        foreach (self::WIDGETS as [$categorie]) {
            ++$comptes[$categorie];
        }

        return array_filter($comptes, static fn (int $nombre): bool => $nombre > 0);
    }

    /** @return list<string> */
    public static function types(): array
    {
        return array_keys(self::WIDGETS);
    }
}
