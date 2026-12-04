<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Demo;

/**
 * Illustrations des vêtements de démonstration, dessinées avec GD (formes simples,
 * aucune image extérieure). PNG plutôt que SVG : le portail ne sert jamais de SVG
 * téléversé. Elles suivent ensuite le circuit normal des photos (ré-encodage, miniature).
 */
final class ImagesVetements
{
    public const MODELES = ['haut', 'manches', 'pantalon', 'robe', 'chaussure', 'bonnet', 'echarpe', 'cintre', 'sac', 'carton'];

    /** Fichier PNG temporaire (à effacer par l'appelant). */
    public static function png(string $modele, string $couleur): string
    {
        $i = imagecreatetruecolor(800, 600);
        if (false === $i) {
            throw new \RuntimeException('GD ne peut pas créer d\'image.');
        }
        imagefill($i, 0, 0, self::c($i, '#f4f1ee'));
        $trait = self::c($i, $couleur);
        $sombre = self::c($i, '#3a3430');
        match ($modele) {
            'manches' => self::polygone($i, [250, 120, 330, 95, 400, 130, 470, 95, 550, 120, 700, 400, 640, 430, 540, 250, 540, 520, 260, 520, 260, 250, 160, 430, 100, 400], $trait, $sombre),
            'pantalon' => self::polygone($i, [270, 90, 530, 90, 560, 530, 440, 530, 400, 230, 360, 530, 240, 530], $trait, $sombre),
            'robe' => self::polygone($i, [320, 90, 480, 90, 500, 230, 620, 520, 180, 520, 300, 230], $trait, $sombre),
            'chaussure' => self::chaussure($i, $trait, $sombre),
            'bonnet' => self::bonnet($i, $trait, $sombre),
            'echarpe' => self::echarpe($i, $trait, $sombre),
            'cintre' => self::cintre($i, $trait, $sombre),
            'sac' => self::sac($i, $trait, $sombre),
            'carton' => self::carton($i, $trait, $sombre),
            default => self::polygone($i, [250, 120, 330, 95, 400, 130, 470, 95, 550, 120, 660, 230, 600, 290, 540, 250, 540, 520, 260, 520, 260, 250, 200, 290, 140, 230], $trait, $sombre),
        };
        $chemin = tempnam(sys_get_temp_dir(), 'vetement').'.png';
        imagepng($i, $chemin);

        return $chemin;
    }

    /** @param list<int> $points */
    private static function polygone(\GdImage $i, array $points, int $remplissage, int $contour): void
    {
        imagefilledpolygon($i, $points, $remplissage);
        imagesetthickness($i, 8);
        imagepolygon($i, $points, $contour);
        imagesetthickness($i, 1);
    }

    private static function chaussure(\GdImage $i, int $trait, int $sombre): void
    {
        self::polygone($i, [180, 220, 330, 220, 360, 330, 600, 360, 640, 430, 180, 430], $trait, $sombre);
        imagefilledrectangle($i, 170, 430, 650, 470, $sombre);
    }

    private static function bonnet(\GdImage $i, int $trait, int $sombre): void
    {
        imagefilledarc($i, 400, 420, 460, 520, 180, 360, $trait, IMG_ARC_PIE);
        imagefilledrectangle($i, 160, 400, 640, 470, $sombre);
        imagefilledellipse($i, 400, 150, 90, 90, $sombre);
    }

    private static function echarpe(\GdImage $i, int $trait, int $sombre): void
    {
        imagefilledrectangle($i, 150, 200, 650, 290, $trait);
        imagefilledrectangle($i, 470, 290, 560, 520, $trait);
        imagesetthickness($i, 6);
        foreach ([180, 260, 340, 420, 500, 580] as $x) {
            imageline($i, $x, 200, $x, 290, $sombre);
        }
        imagesetthickness($i, 1);
    }

    private static function cintre(\GdImage $i, int $trait, int $sombre): void
    {
        imagesetthickness($i, 16);
        imagearc($i, 400, 150, 80, 80, 180, 90, $sombre);
        imageline($i, 400, 190, 130, 360, $sombre);
        imageline($i, 400, 190, 670, 360, $sombre);
        imageline($i, 130, 360, 670, 360, $sombre);
        imagesetthickness($i, 1);
        self::polygone($i, [220, 380, 580, 380, 560, 530, 240, 530], $trait, $sombre);
    }

    private static function sac(\GdImage $i, int $trait, int $sombre): void
    {
        imagesetthickness($i, 18);
        imagearc($i, 400, 230, 260, 220, 180, 360, $sombre);
        imagesetthickness($i, 1);
        self::polygone($i, [200, 230, 600, 230, 640, 520, 160, 520], $trait, $sombre);
    }

    private static function carton(\GdImage $i, int $trait, int $sombre): void
    {
        self::polygone($i, [170, 230, 630, 230, 630, 520, 170, 520], $trait, $sombre);
        self::polygone($i, [170, 230, 260, 140, 720, 140, 630, 230], self::c($i, '#d9b88a'), $sombre);
        imagefilledrectangle($i, 370, 230, 430, 520, $sombre);
    }

    private static function c(\GdImage $i, string $hex): int
    {
        [$r, $g, $b] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        $couleur = imagecolorallocate($i, (int) $r, (int) $g, (int) $b);

        return false === $couleur ? 0 : $couleur;
    }
}
