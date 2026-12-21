<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Demo;

/**
 * Photo de classe de démonstration dessinée avec GD (formes simples, aucune image extérieure, aucun vrai visage) :
 * trois rangs de silhouettes devant un tableau. POSITIONS donne le centre des visages, en coordonnées relatives.
 */
final class ImagePhotoClasse
{
    public const LARGEUR = 960;

    public const HAUTEUR = 640;

    /** @var list<array{0: float, 1: float}> centres des visages (x, y relatifs), rang du fond d'abord */
    public const POSITIONS = [
        [0.2, 0.3], [0.4, 0.3], [0.6, 0.3], [0.8, 0.3],
        [0.1, 0.52], [0.3, 0.52], [0.5, 0.52], [0.7, 0.52], [0.9, 0.52],
        [0.2, 0.74], [0.4, 0.74], [0.6, 0.74], [0.8, 0.74],
    ];

    /** Fichier PNG temporaire, à effacer par l'appelant. */
    public static function png(): string
    {
        $i = imagecreatetruecolor(self::LARGEUR, self::HAUTEUR);
        if (false === $i) {
            throw new \RuntimeException('GD ne peut pas créer d\'image.');
        }
        imagefill($i, 0, 0, self::c($i, '#f4ead5'));
        imagefilledrectangle($i, 180, 30, 780, 150, self::c($i, '#2f5d50'));
        imagefilledrectangle($i, 0, 560, self::LARGEUR, self::HAUTEUR, self::c($i, '#b98b54'));
        $peaux = ['#f1c27d', '#e0ac69', '#c68642', '#8d5524', '#ffdbac'];
        $hauts = ['#3b82f6', '#ef4444', '#10b981', '#f59e0b', '#8b5cf6', '#ec4899'];
        foreach (self::POSITIONS as $n => [$x, $y]) {
            $cx = (int) round($x * self::LARGEUR);
            $cy = (int) round($y * self::HAUTEUR);
            imagefilledellipse($i, $cx, $cy + 70, 120, 110, self::c($i, $hauts[$n % \count($hauts)]));
            imagefilledellipse($i, $cx, $cy, 64, 74, self::c($i, $peaux[$n % \count($peaux)]));
            imagefilledellipse($i, $cx, $cy - 30, 70, 30, self::c($i, '#4b3621'));
        }
        $chemin = tempnam(sys_get_temp_dir(), 'sco').'.png';
        imagepng($i, $chemin);

        return $chemin;
    }

    private static function c(\GdImage $i, string $hex): int
    {
        return (int) imagecolorallocate($i, (int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2)));
    }
}
