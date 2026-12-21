<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/** Vue à l'échelle posée sur une feuille : reçoit des cotes réelles en millimètres. */
final class VuePlan
{
    private const ECHELLES = [5, 6, 10, 15, 20, 25, 30, 40, 50, 75, 100];

    public function __construct(
        public readonly Feuille $feuille,
        private readonly float $origineX,
        private readonly float $origineY,
        public readonly int $echelle,
    ) {
    }

    /**
     * Place l'étendue [x1, y1, x2, y2] du modèle au centre d'un cadre de la feuille, à la plus
     * grande échelle normalisée qui tient.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $cadre
     * @param array{0: float, 1: float, 2: float, 3: float} $etendue
     */
    public static function dans(Feuille $feuille, array $cadre, array $etendue, int $minimum = 5): self
    {
        $retenue = 100;
        foreach (self::ECHELLES as $echelle) {
            if ($echelle >= $minimum && ($etendue[2] - $etendue[0]) / $echelle <= $cadre[2] - $cadre[0] + .01 && ($etendue[3] - $etendue[1]) / $echelle <= $cadre[3] - $cadre[1] + .01) {
                $retenue = $echelle;
                break;
            }
        }

        return new self($feuille, ($cadre[0] + $cadre[2]) / 2 - ($etendue[0] + $etendue[2]) / 2 / $retenue, ($cadre[1] + $cadre[3]) / 2 - ($etendue[1] + $etendue[3]) / 2 / $retenue, $retenue);
    }

    public function x(float $x): float
    {
        return $this->origineX + $x / $this->echelle;
    }

    public function y(float $y): float
    {
        return $this->origineY + $y / $this->echelle;
    }

    public function rect(float $x1, float $y1, float $x2, float $y2, ?string $fond = null, float $trait = .25, string $couleur = Feuille::ENCRE): void
    {
        $this->feuille->rectangle($this->x($x1), $this->y($y1), $this->x($x2), $this->y($y2), $fond, $trait, $couleur);
    }

    /**
     * @param list<array{0: float|int, 1: float|int}> $points
     * @param list<float|int> $tirets
     */
    public function poly(array $points, ?string $fond = null, float $trait = .25, string $couleur = Feuille::ENCRE, array $tirets = [], bool $ferme = true): void
    {
        $this->feuille->polygone(array_map(fn (array $p): array => [$this->x($p[0]), $this->y($p[1])], $points), $fond, $trait, $couleur, $tirets, $ferme);
    }

    /** @param list<float|int> $tirets */
    public function ligne(float $x1, float $y1, float $x2, float $y2, float $trait = .25, string $couleur = Feuille::ENCRE, array $tirets = []): void
    {
        $this->feuille->ligne($this->x($x1), $this->y($y1), $this->x($x2), $this->y($y2), $trait, $couleur, $tirets);
    }

    public function cercle(float $x, float $y, float $rayon, ?string $fond = null, float $trait = .25): void
    {
        $this->feuille->cercle($this->x($x), $this->y($y), $rayon / $this->echelle, $fond, $trait);
    }

    /** @param 'gauche'|'centre'|'droite' $calage */
    public function texte(float $x, float $y, string $texte, float $corps = 2.8, bool $gras = false, string $calage = 'centre', string $couleur = Feuille::ENCRE, float $angle = 0): void
    {
        $this->feuille->texte($this->x($x), $this->y($y), $texte, $corps, $gras, $calage, $couleur, $angle);
    }

    public function repere(float $x, float $y, float $versX, float $versY, string $libelle, bool $aDroite = false): void
    {
        $this->feuille->repere($this->x($x), $this->y($y), $versX, $versY, $libelle, $aDroite);
    }

    /**
     * Chaîne de cotes horizontale, tracée à l'ordonnée $feuilleY de la feuille.
     *
     * @param list<float|int> $abscisses
     * @param list<string> $libelles un par intervalle, sinon la distance
     */
    public function coteH(array $abscisses, float $feuilleY, ?float $depuis = null, array $libelles = [], float $corps = 2.6): void
    {
        sort($abscisses);
        $this->chaine(array_map(fn (float|int $x): float => $this->x((float) $x), $abscisses), $abscisses, $feuilleY, null === $depuis ? null : $this->y($depuis), $libelles, $corps, false);
    }

    /**
     * Chaîne de cotes verticale, tracée à l'abscisse $feuilleX de la feuille.
     *
     * @param list<float|int> $ordonnees
     * @param list<string> $libelles
     */
    public function coteV(array $ordonnees, float $feuilleX, ?float $depuis = null, array $libelles = [], float $corps = 2.6): void
    {
        sort($ordonnees);
        $this->chaine(array_map(fn (float|int $y): float => $this->y((float) $y), $ordonnees), $ordonnees, $feuilleX, null === $depuis ? null : $this->x($depuis), $libelles, $corps, true);
    }

    /** Ligne de sol hachurée. */
    public function sol(float $x1, float $x2): void
    {
        $this->ligne($x1, 0, $x2, 0, .5);
        for ($x = $this->x($x1); $x < $this->x($x2) - 2; $x += 3) {
            $this->feuille->ligne($x + 1.5, $this->y(0), $x, $this->y(0) - 1.6, .12, Feuille::GRIS);
        }
    }

    /**
     * @param list<float> $positions
     * @param list<float|int> $valeurs
     * @param list<string> $libelles
     */
    private function chaine(array $positions, array $valeurs, float $ligne, ?float $depuis, array $libelles, float $corps, bool $verticale): void
    {
        $trait = function (float $a, float $b, float $c, float $d, float $epaisseur, string $couleur = Feuille::ENCRE) use ($verticale): void {
            $verticale ? $this->feuille->ligne($b, $a, $d, $c, $epaisseur, $couleur) : $this->feuille->ligne($a, $b, $c, $d, $epaisseur, $couleur);
        };
        foreach ($positions as $p) {
            $trait($p - .9, $ligne - .9, $p + .9, $ligne + .9, .3);
            if (null !== $depuis) {
                $sens = $ligne > $depuis ? 1 : -1;
                $trait($p, $depuis + $sens, $p, $ligne + $sens * 1.2, .1, Feuille::GRIS);
            }
        }
        $trait($positions[0], $ligne, $positions[\count($positions) - 1], $ligne, .13);
        for ($i = 0; $i < \count($positions) - 1; ++$i) {
            $texte = $libelles[$i] ?? (string) (int) round($valeurs[$i + 1] - $valeurs[$i]);
            $place = $positions[$i + 1] - $positions[$i];
            $largeur = max(.1, Police::largeur($texte, $corps));
            $taille = $largeur < $place - 1 ? $corps : max(1.7, min($corps, $corps * ($place - .6) / $largeur));
            $milieu = ($positions[$i] + $positions[$i + 1]) / 2;
            $verticale ? $this->feuille->texte($ligne - .8, $milieu, $texte, $taille, false, 'centre', Feuille::ENCRE, 90) : $this->feuille->texte($milieu, $ligne + .8, $texte, $taille, false, 'centre');
        }
    }
}
