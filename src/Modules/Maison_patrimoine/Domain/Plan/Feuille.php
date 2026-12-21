<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/**
 * Feuille de dessin en millimètres, origine en bas à gauche. Elle ne retient que des
 * tracés simples ; RenduSvg les montre à l'écran et RenduPdf les imprime, à l'identique.
 *
 * @phpstan-type Trace array{0: string, 1: array<string, mixed>}
 */
final class Feuille
{
    public const ENCRE = '#1d2a30';

    public const GRIS = '#6b7a80';

    public const ROUGE = '#b3401f';

    /** @var list<Trace> */
    private array $traces = [];

    public function __construct(
        public readonly string $titre,
        public readonly float $largeur = 420,
        public readonly float $hauteur = 297,
    ) {
    }

    /** @return list<Trace> */
    public function traces(): array
    {
        return $this->traces;
    }

    /**
     * @param list<array{0: float|int, 1: float|int}> $points
     * @param list<float|int> $tirets
     */
    public function polygone(array $points, ?string $fond = null, float $trait = .25, string $couleur = self::ENCRE, array $tirets = [], bool $ferme = true): void
    {
        $this->traces[] = ['polygone', ['points' => $points, 'fond' => $fond, 'trait' => $trait, 'couleur' => $couleur, 'tirets' => $tirets, 'ferme' => $ferme]];
    }

    /** @param list<float|int> $tirets */
    public function ligne(float $x1, float $y1, float $x2, float $y2, float $trait = .25, string $couleur = self::ENCRE, array $tirets = []): void
    {
        $this->polygone([[$x1, $y1], [$x2, $y2]], null, $trait, $couleur, $tirets, false);
    }

    public function rectangle(float $x1, float $y1, float $x2, float $y2, ?string $fond = null, float $trait = .25, string $couleur = self::ENCRE): void
    {
        $this->polygone([[$x1, $y1], [$x2, $y1], [$x2, $y2], [$x1, $y2]], $fond, $trait, $couleur);
    }

    public function cercle(float $x, float $y, float $rayon, ?string $fond = null, float $trait = .25): void
    {
        $this->traces[] = ['cercle', ['x' => $x, 'y' => $y, 'rayon' => $rayon, 'fond' => $fond, 'trait' => $trait]];
    }

    /** @param 'gauche'|'centre'|'droite' $calage */
    public function texte(float $x, float $y, string $texte, float $corps = 2.8, bool $gras = false, string $calage = 'gauche', string $couleur = self::ENCRE, float $angle = 0): void
    {
        $this->traces[] = ['texte', ['x' => $x, 'y' => $y, 'texte' => $texte, 'corps' => $corps, 'gras' => $gras, 'calage' => $calage, 'couleur' => $couleur, 'angle' => $angle]];
    }

    /** Image déjà réduite et convertie en JPEG ; $x, $y : coin en bas à gauche. */
    public function image(string $jpeg, float $x, float $y, float $largeur, float $hauteur): void
    {
        $this->traces[] = ['image', ['jpeg' => $jpeg, 'x' => $x, 'y' => $y, 'largeur' => $largeur, 'hauteur' => $hauteur]];
    }

    /** Paragraphe coupé à la largeur ; renvoie l'ordonnée de la ligne suivante. */
    public function paragraphe(float $x, float $y, string $texte, float $largeur, float $corps = 2.8, bool $gras = false, string $couleur = self::ENCRE): float
    {
        foreach (Police::couper($texte, $corps, $largeur, $gras) as $ligne) {
            $this->texte($x, $y, $ligne, $corps, $gras, 'gauche', $couleur);
            $y -= $corps * 1.38;
        }

        return $y;
    }

    /**
     * Titre suivi de points. « Intitulé|texte » place l'intitulé en gras au-dessus du texte.
     *
     * @param list<string> $points
     */
    public function notes(float $x, float $y, float $largeur, string $titre, array $points, float $corps = 2.7): float
    {
        $this->texte($x, $y, $titre, 3.6, true);
        $y -= 5.6;
        foreach ($points as $point) {
            if (str_contains($point, '|')) {
                [$intitule, $texte] = explode('|', $point, 2);
                $y = $this->paragraphe($x, $y, $intitule, $largeur, $corps, true);
                $y = $this->paragraphe($x, $y, $texte, $largeur, $corps) - 1.5;
            } else {
                $this->texte($x, $y, '–', $corps);
                $y = $this->paragraphe($x + 3, $y, $point, $largeur - 3, $corps) - 1.2;
            }
        }

        return $y;
    }

    /** Repère : un point sur l'objet, un trait, un libellé. */
    public function repere(float $x, float $y, float $versX, float $versY, string $libelle, bool $aDroite = false): void
    {
        $this->ligne($x, $y, $versX, $versY, .15, self::GRIS);
        $this->cercle($x, $y, .45, self::ENCRE, 0);
        $this->texte($versX + ($aDroite ? -.8 : .8), $versY - .9, $libelle, 2.6, false, $aDroite ? 'droite' : 'gauche');
    }

    /**
     * Tableau à filets ; une ligne d'une seule case est un intertitre. Renvoie l'ordonnée suivante.
     *
     * @param list<float|int> $colonnes largeurs
     * @param list<string> $entete
     * @param list<list<string>> $lignes
     */
    public function tableau(float $x, float $y, array $colonnes, array $entete, array $lignes): float
    {
        $largeur = array_sum($colonnes);
        $ecrire = function (array $cases, bool $gras) use ($x, &$y, $colonnes): void {
            $abscisse = $x;
            foreach ($cases as $i => $case) {
                $this->texte(0 === $i ? $abscisse : $abscisse + $colonnes[$i], $y, $case, 2.7, $gras, 0 === $i ? 'gauche' : 'droite');
                $abscisse += $colonnes[$i];
            }
        };
        $ecrire($entete, true);
        $this->ligne($x, $y - 1.5, $x + $largeur, $y - 1.5, .35);
        $y -= 5.6;
        foreach ($lignes as $cases) {
            if (1 === \count($cases)) {
                $y -= .8;
                $this->texte($x, $y, $cases[0], 2.7, true, 'gauche', self::ROUGE);
            } else {
                $ecrire($cases, false);
            }
            $this->ligne($x, $y - 1.3, $x + $largeur, $y - 1.3, .08, self::GRIS);
            $y -= 4.9;
        }

        return $y;
    }
}
