<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/**
 * Feuilles en PDF 1.4 : tracés vectoriels, polices standard et images JPEG. Aucune
 * commande du système ni bibliothèque : fonctionne sur un hébergement mutualisé.
 */
final class RenduPdf
{
    private const PT = 72 / 25.4;

    /** @var list<string> corps des objets, numérotés à partir de 1 */
    private array $objets = [];

    /** @var array<string, int> empreinte d'une image => objet */
    private array $images = [];

    /** @param list<Feuille> $feuilles */
    public static function rendre(array $feuilles, string $titre): string
    {
        return (new self())->produire($feuilles, $titre);
    }

    /** @param list<Feuille> $feuilles */
    private function produire(array $feuilles, string $titre): string
    {
        // 1 catalogue, 2 arbre des pages, 3 et 4 polices, 5 informations.
        $this->objets = ['<< /Type /Catalog /Pages 2 0 R /Lang (fr-FR) /ViewerPreferences << /DisplayDocTitle true >> >>', '',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            '<< /Title <FEFF'.strtoupper(bin2hex(mb_convert_encoding(mb_scrub($titre, 'UTF-8'), 'UTF-16BE', 'UTF-8'))).'> /Producer (Blobora) >>'];
        $pages = [];
        foreach ($feuilles as $feuille) {
            $utilisees = [];
            $flux = $this->flux($feuille, $utilisees);
            $contenu = $this->ajouter(self::objetFlux($flux));
            $ressources = '/Font << /F1 3 0 R /F2 4 0 R >>';
            if ([] !== $utilisees) {
                $ressources .= ' /XObject << '.implode(' ', array_map(static fn (int $n): string => "/I{$n} {$n} 0 R", array_keys($utilisees))).' >>';
            }
            $pages[] = $this->ajouter(sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << %s >> /Contents %d 0 R >>', self::n($feuille->largeur * self::PT), self::n($feuille->hauteur * self::PT), $ressources, $contenu));
        }
        $this->objets[1] = '<< /Type /Pages /Kids ['.implode(' ', array_map(static fn (int $n): string => $n.' 0 R', $pages)).'] /Count '.\count($pages).' >>';

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $positions = [];
        foreach ($this->objets as $i => $corps) {
            $positions[] = \strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n".$corps."\nendobj\n";
        }
        $debut = \strlen($pdf);
        $nombre = \count($this->objets) + 1;
        $pdf .= "xref\n0 {$nombre}\n0000000000 65535 f \n".implode('', array_map(static fn (int $p): string => sprintf("%010d 00000 n \n", $p), $positions));

        return $pdf."trailer\n<< /Size {$nombre} /Root 1 0 R /Info 5 0 R >>\nstartxref\n{$debut}\n%%EOF\n";
    }

    private function ajouter(string $corps): int
    {
        $this->objets[] = $corps;

        return \count($this->objets);
    }

    private static function objetFlux(string $flux, string $entrees = ''): string
    {
        $compresse = \function_exists('gzcompress') ? gzcompress($flux) : false;
        if (false !== $compresse) {
            [$flux, $entrees] = [$compresse, $entrees.' /Filter /FlateDecode'];
        }

        return '<< /Length '.\strlen($flux).$entrees." >>\nstream\n".$flux."\nendstream";
    }

    /** @param array<int, true> $utilisees images de la page, complétées ici */
    private function flux(Feuille $feuille, array &$utilisees): string
    {
        $flux = self::n(self::PT).' 0 0 '.self::n(self::PT)." 0 0 cm 1 j\n";
        foreach ($feuille->traces() as [$type, $t]) {
            $flux .= match ($type) {
                'polygone' => self::polygone($t),
                'cercle' => self::cercle($t),
                'texte' => self::texte($t),
                'image' => $this->image($t, $utilisees),
                default => '',
            };
        }

        return $flux;
    }

    /** @param array<string, mixed> $t */
    private static function polygone(array $t): string
    {
        $flux = '';
        foreach ($t['points'] as $i => [$x, $y]) {
            $flux .= self::n($x).' '.self::n($y).(0 === $i ? ' m ' : ' l ');
        }
        $tirets = '['.implode(' ', array_map(self::n(...), $t['tirets'])).'] 0 d ';

        return self::peinture($t['fond'], (float) $t['trait'], $t['couleur']).$tirets.$flux.($t['ferme'] ? 'h ' : '').self::operateur($t['fond'], (float) $t['trait'])."\n";
    }

    /** @param array<string, mixed> $t */
    private static function cercle(array $t): string
    {
        [$x, $y, $r] = [(float) $t['x'], (float) $t['y'], (float) $t['rayon']];
        $k = .5523 * $r;
        $courbes = [[$x + $r, $y + $k, $x + $k, $y + $r, $x, $y + $r], [$x - $k, $y + $r, $x - $r, $y + $k, $x - $r, $y], [$x - $r, $y - $k, $x - $k, $y - $r, $x, $y - $r], [$x + $k, $y - $r, $x + $r, $y - $k, $x + $r, $y]];
        $flux = self::n($x + $r).' '.self::n($y).' m ';
        foreach ($courbes as $c) {
            $flux .= implode(' ', array_map(self::n(...), $c)).' c ';
        }

        return self::peinture($t['fond'], (float) $t['trait'], Feuille::ENCRE).'[] 0 d '.$flux.'h '.self::operateur($t['fond'], (float) $t['trait'])."\n";
    }

    /** @param array<string, mixed> $t */
    private static function texte(array $t): string
    {
        $corps = (float) $t['corps'];
        $recul = match ($t['calage']) {
            'centre' => Police::largeur($t['texte'], $corps, $t['gras']) / 2,
            'droite' => Police::largeur($t['texte'], $corps, $t['gras']),
            default => 0.0,
        };
        $angle = deg2rad((float) $t['angle']);
        [$cos, $sin] = [cos($angle), sin($angle)];

        return sprintf("BT %s rg /F%d %s Tf %s %s %s %s %s %s Tm <%s> Tj ET\n", self::rvb($t['couleur']), $t['gras'] ? 2 : 1, self::n($corps), self::n($cos), self::n($sin), self::n(-$sin), self::n($cos),
            self::n($t['x'] - $recul * $cos), self::n($t['y'] - $recul * $sin), bin2hex(Police::winAnsi($t['texte'])));
    }

    /**
     * @param array<string, mixed> $t
     * @param array<int, true> $utilisees
     */
    private function image(array $t, array &$utilisees): string
    {
        $empreinte = hash('sha256', $t['jpeg']);
        if (!isset($this->images[$empreinte])) {
            $taille = getimagesizefromstring($t['jpeg']);
            if (false === $taille || \IMAGETYPE_JPEG !== $taille[2] || 3 !== ($taille['channels'] ?? 3)) {
                return '';
            }
            $this->images[$empreinte] = $this->ajouter(sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream", $taille[0], $taille[1], \strlen($t['jpeg']), $t['jpeg']));
        }
        $n = $this->images[$empreinte];
        $utilisees[$n] = true;

        return sprintf("q %s 0 0 %s %s %s cm /I%d Do Q\n", self::n($t['largeur']), self::n($t['hauteur']), self::n($t['x']), self::n($t['y']), $n);
    }

    private static function peinture(?string $fond, float $trait, string $couleur): string
    {
        return (null === $fond ? '' : self::rvb($fond).' rg ').($trait > 0 ? self::rvb($couleur).' RG '.self::n($trait).' w ' : '');
    }

    private static function operateur(?string $fond, float $trait): string
    {
        return null !== $fond ? ($trait > 0 ? 'B' : 'f') : ($trait > 0 ? 'S' : 'n');
    }

    private static function rvb(string $couleur): string
    {
        return implode(' ', array_map(static fn (string $c): string => self::n(hexdec($c) / 255), str_split(ltrim($couleur, '#'), 2)));
    }

    private static function n(float|int $valeur): string
    {
        $texte = rtrim(rtrim(number_format((float) $valeur, 4, '.', ''), '0'), '.');

        return '-0' === $texte ? '0' : $texte;
    }
}
