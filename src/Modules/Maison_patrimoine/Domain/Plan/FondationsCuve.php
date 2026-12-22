<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/**
 * Abri posé au-dessus d'une cuve enterrée : deux files de pieux acier portent des poutres IPE
 * qui enjambent la cuve ; rien ne s'appuie sur elle. Le regard est sous une trappe du plancher.
 *
 * Même repère que CalculAbri ; les hauteurs sont comptées depuis le sol naturel. Millimètres.
 * La cuve est centrée sous l'abri. Prédimensionnement simplifié, qui ne remplace pas l'étude
 * de sol ni la note de calcul d'un bureau d'études.
 */
final class FondationsCuve
{
    /** Pieu acier Ø 114 environ, à 1 m au moins du flanc de la cuve (notice 4rain). */
    public const PIEU_RAYON = 57;

    public const DISTANCE_CUVE = 1000;

    /** Tolérance d'implantation d'un pieu, ajoutée à la distance à la cuve. */
    public const TOLERANCE = 50;

    /** Débord maximal d'un pieu hors de l'ossature. */
    public const DEBORD_PIEU = 300;

    /** Fouille : 500 autour de la cuve, lit de gravier compacté de 150. */
    public const MARGE_FOUILLE = 500;

    public const LIT = 150;

    /** Solives 45×145 entre les poutres, fourrures 42×145 dans l'âme. */
    public const SOLIVE = 145;

    /** Vide minimal sous l'acier : le sol peut bouger sans pousser l'abri. */
    public const VIDE_MIN = 80;

    /** Plus courte solive coupée par la trappe : de quoi la tenir par deux sabots. */
    public const COUPEE_MIN = 100;

    /** Dessus du couvercle du regard au-dessus du sol. */
    public const COUVERCLE = 50;

    /** IPE retenus (hauteur => module élastique mm³, inertie mm⁴, largeur d'aile, masse kg/m) ; 180 au moins pour loger la fourrure. */
    private const IPE = [
        180 => [146.3e3, 1317e4, 91, 18.8],
        200 => [194.3e3, 1943e4, 100, 22.4],
        220 => [252.0e3, 2772e4, 110, 26.2],
        240 => [324.3e3, 3892e4, 120, 30.7],
        270 => [428.9e3, 5790e4, 135, 36.1],
    ];

    private const LIMITE_ACIER = 235;

    public readonly float $longueur;

    public readonly float $largeur;

    public readonly float $hauteur;

    public readonly float $couverture;

    public readonly float $regardRayon;

    /** Bouts avant et arrière de la cuve, axe du regard. */
    public readonly float $y1;

    public readonly float $y2;

    public readonly float $regardY;

    /** Dessous de la cuve et fond de fouille (négatifs). */
    public readonly float $base;

    public readonly float $fond;

    /** Demi-largeur de la fouille, bouts avant et arrière. */
    public readonly float $fouilleX;

    public readonly float $fouilleY1;

    public readonly float $fouilleY2;

    /** Axe des pieux de droite ; ceux de gauche sont à -$pieuX. */
    public readonly float $pieuX;

    public readonly int $ipe;

    public readonly float $aile;

    public readonly float $masseIpe;

    public readonly float $longueurIpe;

    /** Dessous de l'acier au-dessus du sol. */
    public readonly float $dessousAcier;

    /** Trappe : demi-largeur libre, bords avant et arrière, rang de la travée, axe des solives qui la bordent. */
    public readonly float $trappeX;

    public readonly float $trappeY1;

    public readonly float $trappeY2;

    public readonly int $travee;

    public readonly float $solivesTrappe;

    /** @var list<float> axes des solives coupées par la trappe */
    public readonly array $coupees;

    /** Charge d'un pieu de façade, en tonnes, sans coefficient. */
    public readonly float $chargePieu;

    /** Ancrages au sol : demi-écart et file de poutres. */
    public readonly float $ancrageX;

    public readonly float $ancrageY;

    /** @var array{portee: float, contrainte: float, limite: float, fleche: ?float, fleche_max: ?float} */
    public readonly array $verification;

    /**
     * @param list<float> $rangs axes des files de poutres (profondeur)
     * @param list<float> $solives axes des solives du plancher
     * @param float $bande profondeur de toit portée par le mur avant (m)
     * @param float $appuiRampe milieu de la dallette qui porte le pied de la rampe
     *
     * @throws PlanImpossible
     */
    public function __construct(ParametresAbri $p, float $demiOssature, float $exterieurP, array $rangs, array $solives, float $chargeToit, float $neige, float $bande, float $appuiRampe)
    {
        $this->longueur = $p->n('cuve_longueur');
        $this->largeur = $p->n('cuve_largeur');
        $this->hauteur = $p->n('cuve_hauteur');
        $this->couverture = $p->n('cuve_couverture');
        $this->regardRayon = $p->n('regard_diametre') / 2;
        $this->y1 = $exterieurP / 2 - $this->longueur / 2;
        $this->y2 = $this->y1 + $this->longueur;
        $this->base = -$this->couverture - $this->hauteur;
        $this->fond = $this->base - self::LIT;
        $this->fouilleX = $this->largeur / 2 + self::MARGE_FOUILLE;
        $this->fouilleY1 = $this->y1 - self::MARGE_FOUILLE;
        $this->fouilleY2 = $this->y2 + self::MARGE_FOUILLE;
        if ($this->fouilleY1 < $appuiRampe + 150) {
            throw new PlanImpossible('cuve_longue', 'cuve_longueur', ['maximum' => (int) (floor(($exterieurP - 2 * ($appuiRampe + 150 + self::MARGE_FOUILLE)) / 10) * 10)]);
        }

        $position = $p->n('regard_position');
        if ($position - $this->regardRayon < 100 || $position + $this->regardRayon > $this->longueur - 100) {
            throw new PlanImpossible('regard_cuve', 'regard_position', ['maximum' => (int) ($this->longueur - 100 - $this->regardRayon)]);
        }
        $this->regardY = $this->y1 + $position;

        $minimum = $this->largeur / 2 + self::DISTANCE_CUVE + self::TOLERANCE + self::PIEU_RAYON;
        $this->pieuX = max($demiOssature - 45, ceil($minimum / 50) * 50);
        if ($this->pieuX > $demiOssature + self::DEBORD_PIEU) {
            throw new PlanImpossible('cuve_large', 'cuve_largeur', ['maximum' => (int) (floor(($demiOssature + self::DEBORD_PIEU - self::DISTANCE_CUVE - self::TOLERANCE - self::PIEU_RAYON) * 2 / 10) * 10)]);
        }
        $this->longueurIpe = 2 * $this->pieuX + 100;

        // Files de façade : mur, toit et moitié de travée ; files intermédiaires : plancher seul.
        $travee = ($rangs[1] - $rangs[0]) / 1000;
        $portee = 2 * $this->pieuX / 1000;
        $permanente = max($chargeToit * $bande + .9 + .4 * $travee / 2 + .2, .4 * $travee + .2);
        $variable = max($neige * $bande + 2.5 * $travee / 2, 2.5 * $travee);
        $ultime = 1.35 * $permanente + 1.5 * $variable;
        $retenu = null;
        foreach (self::IPE as $hauteur => [$module, $inertie, $aile, $masse]) {
            $contrainte = $ultime * $portee ** 2 / 8 / $module * 1e6;
            $fleche = 5 * ($permanente + $variable) * ($portee * 1000) ** 4 / (384 * 210000 * $inertie);
            if ($contrainte <= self::LIMITE_ACIER && $fleche <= $portee * 1000 / 300) {
                $retenu = [$hauteur, $aile, $masse, ['portee' => $portee, 'contrainte' => $contrainte, 'limite' => (float) self::LIMITE_ACIER, 'fleche' => $fleche, 'fleche_max' => $portee * 1000 / 300]];
                break;
            }
        }
        if (null === $retenu) {
            throw new PlanImpossible('ipe', 'largeur');
        }
        [$this->ipe, $this->aile, $this->masseIpe, $this->verification] = $retenu;
        $this->dessousAcier = $p->n('plancher') - CalculAbri::PANNEAU_SOL - $this->ipe;
        if ($this->dessousAcier < self::VIDE_MIN) {
            throw new PlanImpossible('plancher_bas', 'plancher', ['minimum' => self::VIDE_MIN + CalculAbri::PANNEAU_SOL + $this->ipe]);
        }
        $this->chargePieu = round((($permanente + $variable) * $this->longueurIpe / 2000 + 1.4) / 9.81, 1);

        // Trappe : entre deux poutres, bordée par les premières solives qui laissent 50 autour du regard.
        $r = $this->regardRayon;
        $rang = null;
        for ($i = 0; $i < \count($rangs) - 1; ++$i) {
            if ($this->regardY > $rangs[$i] && $this->regardY < $rangs[$i + 1]) {
                $rang = $i;
            }
        }
        $y1 = null === $rang ? 0 : $rangs[$rang] + ceil($this->aile / 2);
        $y2 = $y1 + ceil(($this->regardY + $r + 100 - $y1) / 50) * 50;
        // Le chevêtre laisse au moins COUPEE_MIN de solive jusqu'à l'aile de la poutre suivante, jeu de pose compris.
        if (null === $rang || $this->regardY - $r - 50 < $y1 || $y2 + 90 + 2 + self::COUPEE_MIN > $rangs[$rang + 1] - $this->aile / 2) {
            throw new PlanImpossible('regard_poutre', 'regard_position');
        }
        [$this->travee, $this->trappeY1, $this->trappeY2] = [$rang, $y1, $y2];
        $bord = min(array_filter($solives, static fn (float $x): bool => $x - 22.5 >= $r + 50) ?: [INF]);
        if (!is_finite($bord) || $bord > $demiOssature - 160) {
            throw new PlanImpossible('regard_large', 'regard_diametre');
        }
        $this->solivesTrappe = $bord;
        $this->trappeX = $bord - 22.5;
        $this->coupees = array_values(array_filter($solives, static fn (float $x): bool => abs($x) < $bord - 1));

        $this->ancrageX = max(300, $p->n('largeur') / 2 - 350);
        $this->ancrageY = $rangs[intdiv(\count($rangs), 2)];
    }

    /** Axe de l'arrivée d'eau au regard, dans la rehausse, et du trop-plein au bout arrière (sous le sol). */
    public function arrivee(): float
    {
        return -$this->couverture + 160;
    }

    public function tropPlein(): float
    {
        return -$this->couverture - 110;
    }

    /** Distance entre le flanc de la cuve et le bord d'un pieu. */
    public function distancePieux(): float
    {
        return $this->pieuX - self::PIEU_RAYON - $this->largeur / 2;
    }

    /** Volume extrait, en m³. */
    public function volumeFouille(): float
    {
        return 2 * $this->fouilleX * ($this->fouilleY2 - $this->fouilleY1) * -$this->fond / 1e9;
    }

    /** Gravier rond du lit et du remblai, en m³. */
    public function volumeGravier(): float
    {
        return $this->volumeFouille() - $this->longueur * $this->largeur * $this->hauteur / 1e9;
    }

    /** Longueur des solives, entre les ailes de deux poutres, jeu compris. */
    public function longueurSolive(float $travee): int
    {
        return (int) round($travee - $this->aile - 4);
    }

    /** Longueur des solives coupées par la trappe, du chevêtre à la poutre suivante. */
    public function longueurCoupee(float $suivante): int
    {
        return (int) round($suivante - $this->aile / 2 - $this->trappeY2 - 90 - 2);
    }
}
