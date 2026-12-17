<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Demo;

/**
 * Photos de chantier de démonstration, dessinées avec GD (formes simples, aucune image
 * extérieure). Avant et Après partagent le même décor : le comparateur y prend son sens.
 */
final class ImagesMaison
{
    /** Fichier PNG temporaire, à effacer par l'appelant. */
    public static function png(string $scene, bool $fini): string
    {
        $i = imagecreatetruecolor(960, 720);
        if (false === $i) {
            throw new \RuntimeException('GD ne peut pas créer d\'image.');
        }
        imagesetthickness($i, 5);
        match ($scene) {
            'combles' => self::combles($i, $fini),
            'facade' => self::facade($i, $fini),
            'cave' => self::cave($i),
            default => self::jardin($i, $fini),
        };
        $chemin = tempnam(sys_get_temp_dir(), 'maison').'.png';
        imagepng($i, $chemin);

        return $chemin;
    }

    /** Sous la charpente : plancher nu, puis isolant posé entre les chevrons. */
    private static function combles(\GdImage $i, bool $fini): void
    {
        imagefill($i, 0, 0, self::c($i, $fini ? '#f5efe4' : '#8a7a68'));
        imagefilledpolygon($i, [0, 0, 480, 0, 0, 520], self::c($i, $fini ? '#e8c98f' : '#5d4a38'));
        imagefilledpolygon($i, [960, 0, 480, 0, 960, 520], self::c($i, $fini ? '#e8c98f' : '#5d4a38'));
        $bois = self::c($i, $fini ? '#b98b54' : '#3f2f22');
        for ($n = 0; $n < 5; ++$n) {
            imagefilledpolygon($i, [$n * 100, 0, $n * 100 + 26, 0, 0, 548 - $n * 108, 0, 520 - $n * 108], $bois);
            imagefilledpolygon($i, [960 - $n * 100, 0, 934 - $n * 100, 0, 960, 548 - $n * 108, 960, 520 - $n * 108], $bois);
        }
        imagefilledrectangle($i, 0, 560, 960, 720, self::c($i, $fini ? '#c79a63' : '#4c3b2d'));
        for ($x = 0; $x < 960; $x += 120) {
            imageline($i, $x, 560, $x - 60, 720, $bois);
        }
        imagefilledrectangle($i, 400, 260, 560, 420, self::c($i, '#cfe6f5'));
        imagerectangle($i, 400, 260, 560, 420, $bois);
        imageline($i, 480, 260, 480, 420, $bois);
    }

    /** Le long du mur : ancienne cuve, puis unité extérieure de la pompe à chaleur. */
    private static function facade(\GdImage $i, bool $fini): void
    {
        imagefill($i, 0, 0, self::c($i, '#bcd9ea'));
        imagefilledrectangle($i, 0, 120, 960, 560, self::c($i, $fini ? '#f3ead9' : '#cfc3ad'));
        imagefilledrectangle($i, 0, 560, 960, 720, self::c($i, $fini ? '#86a86b' : '#8d8571'));
        $trait = self::c($i, '#3a3430');
        imagefilledrectangle($i, 120, 220, 320, 420, self::c($i, '#e0f2fe'));
        imagerectangle($i, 120, 220, 320, 420, $trait);
        imageline($i, 220, 220, 220, 420, $trait);
        if ($fini) {
            imagefilledrectangle($i, 500, 380, 820, 580, self::c($i, '#fafafa'));
            imagerectangle($i, 500, 380, 820, 580, $trait);
            foreach ([160, 110, 60] as $d) {
                imageellipse($i, 620, 480, $d, $d, $trait);
            }
            imageline($i, 730, 400, 730, 560, $trait);

            return;
        }
        imagefilledrectangle($i, 520, 340, 800, 600, self::c($i, '#7c5a3c'));
        imagefilledellipse($i, 660, 340, 280, 80, self::c($i, '#93704f'));
        imagerectangle($i, 520, 340, 800, 600, $trait);
        imageline($i, 560, 380, 620, 560, self::c($i, '#b45309'));
    }

    private static function jardin(\GdImage $i, bool $fini): void
    {
        imagefill($i, 0, 0, self::c($i, '#cfe6f5'));
        imagefilledrectangle($i, 0, 360, 960, 720, self::c($i, '#86a86b'));
        imagefilledellipse($i, 780, 260, 260, 260, self::c($i, '#4d7c4a'));
        imagefilledrectangle($i, 765, 360, 795, 480, self::c($i, '#6b4a2f'));
        imagefilledellipse($i, 360, 560, 420, 170, self::c($i, $fini ? '#7fa163' : '#6b4a2f'));
        if ($fini) {
            imagefilledellipse($i, 360, 560, 110, 50, self::c($i, '#4b5563'));
        }
    }

    /** Un ballon d'eau chaude au mur, ses deux tuyaux et son réglage. */
    private static function cave(\GdImage $i): void
    {
        imagefill($i, 0, 0, self::c($i, '#dfe4e8'));
        imagefilledrectangle($i, 0, 620, 960, 720, self::c($i, '#9aa3ab'));
        imagefilledrectangle($i, 440, 500, 455, 620, self::c($i, '#2f6fb0'));
        imagefilledrectangle($i, 505, 500, 520, 620, self::c($i, '#b0432f'));
        imagefilledrectangle($i, 350, 160, 610, 500, self::c($i, '#ffffff'));
        imagefilledellipse($i, 480, 160, 260, 90, self::c($i, '#ffffff'));
        imagefilledellipse($i, 480, 500, 260, 70, self::c($i, '#eef1f3'));
        imagefilledellipse($i, 480, 420, 60, 60, self::c($i, '#3d4852'));
        imageline($i, 480, 420, 480, 398, self::c($i, '#ffffff'));
    }

    private static function c(\GdImage $i, string $hex): int
    {
        $couleur = imagecolorallocate($i, (int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2)));

        return false === $couleur ? 0 : $couleur;
    }
}
