<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Demo;

/**
 * Illustrations des jouets de démonstration, dessinées avec GD (formes simples,
 * aucune image extérieure, PNG : le portail ne sert jamais de SVG téléversé).
 */
final class ImagesJouets
{
    public const MODELES = ['briques', 'ballon', 'peluche', 'voiture', 'jeu', 'boite'];

    /** Fichier PNG temporaire (à effacer par l'appelant). */
    public static function png(string $modele, string $couleur): string
    {
        $i = imagecreatetruecolor(800, 600);
        if (false === $i) {
            throw new \RuntimeException('GD ne peut pas créer d\'image.');
        }
        imagefill($i, 0, 0, self::c($i, '#f4f1ee'));
        $teinte = self::c($i, $couleur);
        $sombre = self::c($i, '#3a3430');
        $clair = self::c($i, '#ffffff');
        imagesetthickness($i, 6);
        switch ($modele) {
            case 'briques':
                foreach ([[200, 330, 400, 480], [400, 330, 600, 480], [300, 180, 500, 330]] as [$x1, $y1, $x2, $y2]) {
                    imagefilledrectangle($i, $x1, $y1, $x2, $y2, $teinte);
                    imagerectangle($i, $x1, $y1, $x2, $y2, $sombre);
                    imagefilledellipse($i, $x1 + 55, $y1 - 12, 60, 28, $teinte);
                    imagefilledellipse($i, $x2 - 55, $y1 - 12, 60, 28, $teinte);
                }
                break;
            case 'ballon':
                imagefilledellipse($i, 400, 300, 380, 380, $teinte);
                imageellipse($i, 400, 300, 380, 380, $sombre);
                imagearc($i, 400, 300, 380, 140, 0, 360, $clair);
                break;
            case 'peluche':
                imagefilledellipse($i, 290, 160, 120, 120, $teinte);
                imagefilledellipse($i, 510, 160, 120, 120, $teinte);
                imagefilledellipse($i, 400, 260, 260, 240, $teinte);
                imagefilledellipse($i, 400, 450, 300, 260, $teinte);
                imagefilledellipse($i, 355, 240, 26, 26, $sombre);
                imagefilledellipse($i, 445, 240, 26, 26, $sombre);
                imagefilledellipse($i, 400, 300, 50, 36, $sombre);
                break;
            case 'voiture':
                imagefilledrectangle($i, 150, 300, 650, 420, $teinte);
                imagefilledpolygon($i, [260, 300, 320, 200, 500, 200, 560, 300], $teinte);
                imagefilledpolygon($i, [300, 295, 340, 220, 395, 220, 395, 295], $clair);
                imagefilledpolygon($i, [415, 295, 415, 220, 480, 220, 520, 295], $clair);
                imagefilledellipse($i, 270, 430, 110, 110, $sombre);
                imagefilledellipse($i, 530, 430, 110, 110, $sombre);
                break;
            case 'jeu':
                imagefilledrectangle($i, 180, 140, 620, 460, $teinte);
                imagerectangle($i, 180, 140, 620, 460, $sombre);
                for ($x = 0; $x < 4; ++$x) {
                    for ($y = 0; $y < 3; ++$y) {
                        if (0 === ($x + $y) % 2) {
                            imagefilledrectangle($i, 200 + $x * 100, 160 + $y * 100, 290 + $x * 100, 250 + $y * 100, $clair);
                        }
                    }
                }
                break;
            default:
                imagefilledpolygon($i, [200, 220, 400, 140, 600, 220, 600, 480, 200, 480], $teinte);
                imagepolygon($i, [200, 220, 400, 140, 600, 220, 600, 480, 200, 480], $sombre);
                imageline($i, 200, 220, 600, 220, $sombre);
        }
        $chemin = tempnam(sys_get_temp_dir(), 'jouet').'.png';
        imagepng($i, $chemin);

        return $chemin;
    }

    private static function c(\GdImage $i, string $hex): int
    {
        $couleur = imagecolorallocate($i, (int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2)));

        return false === $couleur ? 0 : $couleur;
    }
}
