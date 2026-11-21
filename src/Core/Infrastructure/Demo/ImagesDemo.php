<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Demo;

/**
 * Illustrations génériques des données de démonstration, dessinées avec GD
 * (aucune image extérieure, aucun droit d'auteur). Elles suivent ensuite le
 * circuit normal des photos (ré-encodage, miniature) : PNG plutôt que SVG, car
 * le portail ne sert jamais de SVG (risque de script dans l'image).
 */
final class ImagesDemo
{
    public const MODELES = ['velo', 'cargo', 'enfant', 'casque', 'accessoire'];

    /**
     * Fichier PNG temporaire (à effacer par l'appelant).
     *
     * @param string $couleur couleur principale `#rrggbb`
     */
    public static function png(string $modele, string $couleur): string
    {
        $image = imagecreatetruecolor(800, 600);
        if (false === $image) {
            throw new \RuntimeException('GD ne peut pas créer d\'image.');
        }
        imagefill($image, 0, 0, self::couleur($image, '#eef1ec'));
        imagefilledrectangle($image, 0, 470, 800, 600, self::couleur($image, '#dfe4dc'));
        $trait = self::couleur($image, $couleur);
        $gris = self::couleur($image, '#3c4740');

        match ($modele) {
            'cargo' => self::velo($image, $trait, $gris, 1.0, true),
            'enfant' => self::velo($image, $trait, $gris, 0.7, false),
            'casque' => self::casque($image, $trait, $gris),
            'accessoire' => self::accessoire($image, $trait, $gris),
            default => self::velo($image, $trait, $gris, 1.0, false),
        };

        $chemin = tempnam(sys_get_temp_dir(), 'demo').'.png';
        imagepng($image, $chemin);

        return $chemin;
    }

    private static function velo(\GdImage $i, int $trait, int $gris, float $echelle, bool $cargo): void
    {
        $r = (int) (105 * $echelle);
        $sol = 465;
        $arriere = [250, $sol - $r];
        $avant = [$cargo ? 610 : 560, $sol - $r];
        foreach ([$arriere, $avant] as [$x, $y]) {
            self::cercle($i, $x, $y, $r, 14, $gris);
            self::cercle($i, $x, $y, 10, 10, $gris);
        }
        $pedalier = [(int) ($arriere[0] + 120 * $echelle), $sol - $r + 10];
        $selle = [(int) ($arriere[0] + 95 * $echelle), (int) ($sol - $r - 165 * $echelle)];
        $direction = [(int) ($avant[0] - 45 * $echelle), (int) ($sol - $r - 150 * $echelle)];
        imagesetthickness($i, 16);
        imageline($i, $arriere[0], $arriere[1], $pedalier[0], $pedalier[1], $trait);
        imageline($i, $arriere[0], $arriere[1], $selle[0], $selle[1], $trait);
        imageline($i, $pedalier[0], $pedalier[1], $selle[0], $selle[1], $trait);
        imageline($i, $pedalier[0], $pedalier[1], $direction[0], $direction[1], $trait);
        imageline($i, $selle[0], $selle[1] + 20, $direction[0], $direction[1] + 10, $trait);
        imageline($i, $direction[0], $direction[1], $avant[0], $avant[1], $trait);
        imagesetthickness($i, 12);
        imageline($i, $selle[0] - 45, $selle[1] - 12, $selle[0] + 35, $selle[1] - 12, $gris);
        imageline($i, $direction[0] - 10, $direction[1] - 25, $direction[0] + 40, $direction[1] - 35, $gris);
        if ($cargo) {
            imagefilledrectangle($i, $pedalier[0] + 110, $sol - $r - 120, $avant[0] - 25, $sol - $r - 10, $trait);
        }
        imagesetthickness($i, 1);
    }

    private static function casque(\GdImage $i, int $trait, int $gris): void
    {
        imagefilledarc($i, 400, 380, 420, 380, 180, 360, $trait, IMG_ARC_PIE);
        imagesetthickness($i, 14);
        imageline($i, 190, 380, 610, 380, $gris);
        foreach ([300, 400, 500] as $x) {
            imagefilledellipse($i, $x, 270, 50, 22, self::couleur($i, '#eef1ec'));
        }
        imagesetthickness($i, 1);
    }

    private static function accessoire(\GdImage $i, int $trait, int $gris): void
    {
        imagefilledrectangle($i, 250, 190, 550, 440, $trait);
        imagesetthickness($i, 14);
        imagerectangle($i, 250, 190, 550, 440, $gris);
        imagearc($i, 400, 190, 160, 140, 180, 360, $gris);
        imagesetthickness($i, 1);
    }

    private static function cercle(\GdImage $i, int $x, int $y, int $rayon, int $epaisseur, int $couleur): void
    {
        for ($k = 0; $k < $epaisseur; ++$k) {
            imageellipse($i, $x, $y, 2 * ($rayon - $k), 2 * ($rayon - $k), $couleur);
            imageellipse($i, $x, $y, 2 * ($rayon - $k) + 1, 2 * ($rayon - $k), $couleur);
        }
    }

    private static function couleur(\GdImage $i, string $hex): int
    {
        $c = (int) imagecolorallocate($i, (int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2)));

        return $c;
    }
}
