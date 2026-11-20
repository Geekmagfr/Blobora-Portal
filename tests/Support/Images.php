<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Support;

/** Fabrique d'images de test (dont une « photo de téléphone » avec position GPS). */
final class Images
{
    public static function jpeg(string $dossier, int $largeur, int $hauteur, string $nom = 'photo.jpg'): string
    {
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagefilledrectangle($image, 0, 0, intdiv($largeur, 2), $hauteur, (int) imagecolorallocate($image, 200, 40, 40));
        $chemin = $dossier.'/'.$nom;
        imagejpeg($image, $chemin, 90);

        return $chemin;
    }

    public static function png(string $dossier, int $largeur, int $hauteur, string $nom = 'logo.png'): string
    {
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledellipse($image, intdiv($largeur, 2), intdiv($hauteur, 2), $largeur, $hauteur, (int) imagecolorallocate($image, 30, 120, 60));
        $chemin = $dossier.'/'.$nom;
        imagepng($image, $chemin);

        return $chemin;
    }

    /**
     * JPEG portant un bloc EXIF : orientation, latitude GPS 44° 50' N et un
     * texte repérable (« Artist »), comme une photo prise au téléphone.
     */
    public static function jpegAvecGps(string $dossier, int $largeur, int $hauteur, int $orientation = 1): string
    {
        $chemin = self::jpeg($dossier, $largeur, $hauteur, 'telephone.jpg');
        $artiste = "TRACE-EXIF\0";
        // IFD0 : 3 entrées (Orientation, Artist, pointeur GPS).
        $ifd0 = 8;
        $tailleIfd0 = 2 + 3 * 12 + 4;
        $artisteDecalage = $ifd0 + $tailleIfd0;
        $gps = $artisteDecalage + \strlen($artiste) + (\strlen($artiste) % 2);
        $tailleGps = 2 + 2 * 12 + 4;
        $rationnels = $gps + $tailleGps;

        $tiff = "II\x2A\x00".pack('V', $ifd0);
        $tiff .= pack('v', 3)
            .pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            .pack('vvVV', 0x013B, 2, \strlen($artiste), $artisteDecalage)
            .pack('vvVV', 0x8825, 4, 1, $gps)
            .pack('V', 0);
        $tiff .= $artiste.str_repeat("\0", \strlen($artiste) % 2);
        $tiff .= pack('v', 2)
            .pack('vvV', 0x0001, 2, 2)."N\0\0\0"
            .pack('vvVV', 0x0002, 5, 3, $rationnels)
            .pack('V', 0);
        $tiff .= pack('VVVVVV', 44, 1, 50, 1, 0, 1);

        $app1 = "Exif\0\0".$tiff;
        $segment = "\xFF\xE1".pack('n', \strlen($app1) + 2).$app1;
        $contenu = (string) file_get_contents($chemin);
        file_put_contents($chemin, substr($contenu, 0, 2).$segment.substr($contenu, 2));

        return $chemin;
    }
}
