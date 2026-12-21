<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/**
 * Chasses des polices standard Helvetica et Helvetica-Bold (codage WinAnsi, millièmes du corps) :
 * elles suffisent à mesurer et couper un texte, sans embarquer de police dans le PDF.
 */
final class Police
{
    /** @var list<int> octets 32 à 255 */
    private const NORMALE = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584, 350,
        556, 350, 222, 556, 333, 1000, 556, 556, 333, 1000, 667, 333, 1000, 350, 611, 350,
        350, 222, 222, 333, 333, 350, 556, 1000, 333, 1000, 500, 333, 944, 350, 500, 667,
        278, 333, 556, 556, 556, 556, 260, 556, 333, 737, 370, 556, 584, 333, 737, 333,
        400, 584, 333, 333, 333, 556, 537, 278, 333, 333, 365, 556, 834, 834, 834, 611,
        667, 667, 667, 667, 667, 667, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278,
        722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611,
        556, 556, 556, 556, 556, 556, 889, 500, 556, 556, 556, 556, 278, 278, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 584, 611, 556, 556, 556, 556, 500, 556, 500,
    ];

    /** @var list<int> octets 32 à 255 */
    private const GRASSE = [
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584, 350,
        556, 350, 278, 556, 500, 1000, 556, 556, 333, 1000, 667, 333, 1000, 350, 611, 350,
        350, 278, 278, 500, 500, 350, 556, 1000, 333, 1000, 556, 333, 944, 350, 500, 667,
        278, 333, 556, 556, 556, 556, 280, 556, 333, 737, 370, 556, 584, 333, 737, 333,
        400, 584, 333, 333, 333, 611, 556, 278, 333, 333, 365, 556, 834, 834, 834, 611,
        722, 722, 722, 722, 722, 722, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278,
        722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611,
        556, 556, 556, 556, 556, 556, 889, 556, 556, 556, 556, 556, 278, 278, 278, 278,
        611, 611, 611, 611, 611, 611, 611, 584, 611, 611, 611, 611, 611, 556, 611, 556,
    ];

    /** Texte UTF-8 ramené au jeu WinAnsi ; un signe absent devient « ? ». */
    public static function winAnsi(string $texte): string
    {
        $texte = strtr($texte, ['≈' => '~', '→' => '>', '←' => '<', '≥' => '>=', '≤' => '<=', '−' => '-', "\u{202F}" => "\u{00A0}", "\u{2009}" => "\u{00A0}", "\t" => ' ']);
        $sortie = '';
        foreach (mb_str_split(mb_scrub($texte, 'UTF-8'), 1, 'UTF-8') as $signe) {
            if ("\u{FE0F}" === $signe || "\u{200D}" === $signe) {
                continue;
            }
            $octet = mb_convert_encoding($signe, 'Windows-1252', 'UTF-8');
            $sortie .= '?' === $octet || 1 !== \strlen($octet) || \ord($octet) < 32 ? '?' : $octet;
        }

        return $sortie;
    }

    /** Largeur d'un texte dans l'unité du corps. */
    public static function largeur(string $texte, float $corps, bool $gras = false): float
    {
        $chasses = $gras ? self::GRASSE : self::NORMALE;
        $total = 0;
        foreach (str_split(self::winAnsi($texte)) as $octet) {
            $total += '' === $octet ? 0 : $chasses[\ord($octet) - 32];
        }

        return $total * $corps / 1000;
    }

    /** @return list<string> lignes qui tiennent dans la largeur ; un mot trop long est coupé */
    public static function couper(string $texte, float $corps, float $largeur, bool $gras = false): array
    {
        $lignes = [];
        $courante = '';
        foreach (preg_split('/ +/', trim($texte)) ?: [] as $mot) {
            $essai = '' === $courante ? $mot : $courante.' '.$mot;
            if (self::largeur($essai, $corps, $gras) <= $largeur) {
                $courante = $essai;
                continue;
            }
            if ('' !== $courante) {
                $lignes[] = $courante;
            }
            $courante = '';
            foreach (mb_str_split($mot) as $signe) {
                if ('' !== $courante && self::largeur($courante.$signe, $corps, $gras) > $largeur) {
                    $lignes[] = $courante;
                    $courante = '';
                }
                $courante .= $signe;
            }
        }
        $lignes[] = $courante;

        return $lignes;
    }
}
