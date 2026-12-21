<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/** Feuille en SVG autonome : attributs de présentation seulement, aucun style ni script. */
final class RenduSvg
{
    public static function rendre(Feuille $feuille): string
    {
        $h = $feuille->hauteur;
        $svg = sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %s %s" width="%1$smm" height="%2$smm" font-family="Arial, Helvetica, sans-serif"><title>%s</title><rect width="100%%" height="100%%" fill="#ffffff"/>',
            self::n($feuille->largeur), self::n($h), self::e($feuille->titre));
        foreach ($feuille->traces() as [$type, $t]) {
            $svg .= match ($type) {
                'polygone' => self::polygone($t, $h),
                'cercle' => sprintf('<circle cx="%s" cy="%s" r="%s" fill="%s"%s/>', self::n($t['x']), self::n($h - $t['y']), self::n($t['rayon']), $t['fond'] ?? 'none', $t['trait'] > 0 ? ' stroke="'.Feuille::ENCRE.'" stroke-width="'.self::n($t['trait']).'"' : ''),
                'texte' => sprintf('<text x="%s" y="%s" font-size="%s" fill="%s"%s%s%s>%s</text>', self::n($t['x']), self::n($h - $t['y']), self::n($t['corps']), $t['couleur'], $t['gras'] ? ' font-weight="bold"' : '',
                    ['gauche' => '', 'centre' => ' text-anchor="middle"', 'droite' => ' text-anchor="end"'][$t['calage']],
                    0.0 === (float) $t['angle'] ? '' : sprintf(' transform="rotate(%s %s %s)"', self::n(-$t['angle']), self::n($t['x']), self::n($h - $t['y'])), self::e($t['texte'])),
                'image' => sprintf('<image x="%s" y="%s" width="%s" height="%s" href="data:image/jpeg;base64,%s"/>', self::n($t['x']), self::n($h - $t['y'] - $t['hauteur']), self::n($t['largeur']), self::n($t['hauteur']), base64_encode($t['jpeg'])),
                default => '',
            };
        }

        return $svg.'</svg>';
    }

    /** @param array<string, mixed> $t */
    private static function polygone(array $t, float $h): string
    {
        $points = implode(' ', array_map(static fn (array $p): string => self::n($p[0]).','.self::n($h - $p[1]), $t['points']));

        return sprintf('<%s points="%s" fill="%s"%s%s/>', $t['ferme'] ? 'polygon' : 'polyline', $points, $t['fond'] ?? 'none',
            $t['trait'] > 0 ? ' stroke="'.$t['couleur'].'" stroke-width="'.self::n($t['trait']).'" stroke-linejoin="round"' : '',
            [] === $t['tirets'] ? '' : ' stroke-dasharray="'.implode(' ', array_map(self::n(...), $t['tirets'])).'"');
    }

    private static function n(float|int $valeur): string
    {
        return rtrim(rtrim(number_format((float) $valeur, 3, '.', ''), '0'), '.');
    }

    private static function e(string $texte): string
    {
        // Les caractères de contrôle rendraient le XML invalide.
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', mb_scrub($texte, 'UTF-8')) ?? '', \ENT_QUOTES | \ENT_XML1, 'UTF-8');
    }
}
