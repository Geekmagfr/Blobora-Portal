<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/**
 * Géométrie, sections de bois et quantités d'un abri à vélos sur plots, toit à une pente végétalisé.
 *
 * Repère : x en largeur (0 au centre), y en profondeur (0 au nu extérieur des montants avant),
 * hauteurs comptées depuis le plancher fini, sauf mention « sol ». Millimètres.
 *
 * Prédimensionnement simplifié d'après l'Eurocode 5 (bois C24) : il choisit la plus petite
 * section courante qui convient et ne remplace pas une note de calcul.
 */
final class CalculAbri
{
    /** Largeur des montants, lame d'air 22 + bardage 21 posés sur l'OSB, débords du toit. */
    public const MONTANT = 95;

    public const LAME_ET_BARDAGE = 43;

    public const DEBORD_AVANT = 300;

    public const DEBORD_ARRIERE = 200;

    public const DEBORD_COTE = 150;

    public const PANNEAU_SOL = 21;

    public const OSB_TOIT = 18;

    /** Trumeau minimal de part et d'autre de la porte : il porte le contreventement. */
    public const TRUMEAU_MIN = 400;

    private const HAUTEURS = [145, 195, 220];

    private const FLEXION_ABRITEE = 14.8;

    private const FLEXION_DEHORS = 12.9;

    private const CISAILLEMENT_DEHORS = 2.15;

    private const PRESSION_SOL = 120;

    /** OSB des murs : 12, ou 18 pour un abri renforcé ; peau = OSB + lame d'air + bardage. */
    public readonly int $osbMurs;

    public readonly float $peau;

    public readonly float $exterieurL;

    public readonly float $exterieurP;

    /** Demi-largeurs : ossature, bardage, toit. */
    public readonly float $demiOssature;

    public readonly float $demiBardage;

    public readonly float $demiToit;

    public readonly float $toitAvant;

    public readonly float $toitArriere;

    public readonly float $pente;

    public readonly float $porteBrute;

    public readonly float $porteHauteurBrute;

    public readonly int $vantaux;

    public readonly float $trumeau;

    public readonly int $chevron;

    public readonly int $linteau;

    public readonly int $poutre;

    public readonly float $sabliereAvant;

    public readonly int $sabliereArriere;

    public readonly float $dessousPoutre;

    public readonly float $rampe;

    /** Hauteur du relevé d'étanchéité au-dessus de l'OSB : dépasse toujours le tapis végétal. */
    public readonly int $releve;

    /** Côté d'un plot carré. */
    public readonly int $plot;

    /** @var list<float> */
    public readonly array $plotsX;

    /** @var list<float> */
    public readonly array $plotsY;

    /** @var list<float> axes des solives, solives de rive doublées non comprises */
    public readonly array $solives;

    /** @var list<float> axes des chevrons, de rive compris */
    public readonly array $chevrons;

    public readonly float $longueurChevron;

    /** @var list<float> montants avant à droite de la porte : court, long, intermédiaires, angle */
    public readonly array $montantsAvant;

    /** @var list<float> */
    public readonly array $montantsArriere;

    /** @var list<float> distance au nu intérieur du mur avant */
    public readonly array $montantsCote;

    /** Charges en kN/m² : permanente du toit et neige. */
    public readonly float $chargeToit;

    public readonly float $neige;

    /** @var array<string, array{portee: float, contrainte: float, limite: float, fleche: ?float, fleche_max: ?float}> */
    public readonly array $verifications;

    /** Pression sur le sol sous le plot le plus chargé (kPa) ; 0 sur une cuve, où l'étude de sol fixe les pieux. */
    public readonly float $pressionSol;

    /** Pieux, poutres acier, cuve et trappe ; null sur plots. */
    public readonly ?FondationsCuve $cuve;

    /** @throws PlanImpossible */
    public function __construct(public readonly ParametresAbri $parametres)
    {
        $l = $parametres->n('largeur');
        $p = $parametres->n('profondeur');
        $porte = $parametres->n('porte_largeur');
        $this->osbMurs = $parametres->renforce() ? 18 : 12;
        $this->peau = $this->osbMurs + self::LAME_ET_BARDAGE;
        $this->exterieurL = $l + 2 * self::MONTANT;
        $this->exterieurP = $p + 2 * self::MONTANT;
        $this->demiOssature = $this->exterieurL / 2;
        $this->demiBardage = $this->demiOssature + $this->peau;
        $this->demiToit = $this->demiBardage + self::DEBORD_COTE;
        $this->toitAvant = -$this->peau - self::DEBORD_AVANT;
        $this->toitArriere = $this->exterieurP + $this->peau + self::DEBORD_ARRIERE;
        $this->pente = $parametres->n('pente') / 100;
        $this->porteBrute = $porte + 100;
        $this->porteHauteurBrute = $parametres->n('porte_hauteur') + 50;
        $this->vantaux = $porte <= 1100 ? 1 : 2;
        $this->trumeau = ($this->exterieurL - $this->porteBrute) / 2;
        if ($this->trumeau < self::TRUMEAU_MIN) {
            throw new PlanImpossible('porte_large', 'porte_largeur', ['maximum' => (int) ($this->exterieurL - 100 - 2 * self::TRUMEAU_MIN)]);
        }

        $this->plotsY = self::repartir(45, $this->exterieurP - 45, 1600);
        $this->solives = self::repartir(-$this->demiOssature + 22.5, $this->demiOssature - 22.5, 400);
        $this->releve = max(150, (int) (ceil(($parametres->n('substrat') + 90) / 10) * 10));
        $this->longueurChevron = round(($this->toitArriere - $this->toitAvant) * $this->rampant());

        $court = $this->porteBrute / 2 + 22.5;
        $angle = $this->demiOssature - 22.5;
        $avant = [$court, $court + 45];
        for ($x = $court + 645; $x < $angle - 150; $x += 600) {
            $avant[] = $x;
        }
        $this->montantsAvant = [...$avant, $angle];
        $arriere = [-$angle, $angle];
        for ($x = 0; $x < $angle - 150; $x += 600) {
            $arriere[] = (float) $x;
            $arriere[] = (float) -$x;
        }
        $arriere = array_values(array_unique($arriere, \SORT_NUMERIC));
        sort($arriere);
        $this->montantsArriere = $arriere;
        $cote = [22.5];
        for ($s = 600; $s < $p - 150; $s += 600) {
            $cote[] = (float) $s;
        }
        $this->montantsCote = [...$cote, $p - 22.5];

        $this->chargeToit = (36 + 1.4 * $parametres->n('substrat')) / 100 + .4;
        $this->neige = $parametres->n('neige') / 100;
        $this->rampe = round($parametres->n('plancher') / $parametres->n('rampe_pente') * 100);
        $verifications = [];
        [$this->chevron, $verifications['chevron'], $this->chevrons] = $this->choisirChevron();
        [$this->linteau, $verifications['linteau']] = $this->choisirLinteau();
        if ($parametres->surCuve()) {
            $this->cuve = new FondationsCuve($parametres, $this->demiOssature, $this->exterieurP, $this->plotsY, $this->solives, $this->chargeToit, $this->neige, $this->bandeAvant(), $this->appuiRampe());
            $this->plotsX = [-$this->cuve->pieuX, $this->cuve->pieuX];
            $this->poutre = $this->cuve->ipe;
            $verifications['ipe'] = $this->cuve->verification;
            [$this->plot, $this->pressionSol] = [2 * FondationsCuve::PIEU_RAYON, 0.0];
        } else {
            $this->cuve = null;
            $this->plotsX = self::repartir(-($this->exterieurL - 90) / 2, ($this->exterieurL - 90) / 2, 1600);
            [$this->poutre, $verifications['poutre']] = $this->choisirPoutre();
            [$this->plot, $this->pressionSol] = $this->choisirPlot();
        }
        $this->verifications = $verifications;

        $this->sabliereAvant = $this->porteHauteurBrute + $this->linteau + 90;
        $this->sabliereArriere = (int) floor($this->sousFace(self::MONTANT + $p));
        if ($this->sabliereArriere < 1750) {
            throw new PlanImpossible('fond_bas', 'pente', ['hauteur' => $this->sabliereArriere]);
        }
        $this->dessousPoutre = $parametres->n('plancher') - self::PANNEAU_SOL - $this->poutre;
        if (null === $this->cuve && $this->dessousPoutre < 100) {
            throw new PlanImpossible('plancher_bas', 'plancher', ['minimum' => 100 + self::PANNEAU_SOL + $this->poutre]);
        }
    }

    /** Milieu de la dallette qui porte le pied des lambourdes de la rampe. */
    public function appuiRampe(): float
    {
        $ffl = $this->parametres->n('plancher');

        return -$this->peau - ($ffl - 173) / ($ffl / $this->rampe) - 100;
    }

    /** Longueur réelle sur longueur horizontale, le long de la pente. */
    public function rampant(): float
    {
        return sqrt(1 + $this->pente ** 2);
    }

    /** Sous-face des chevrons à la profondeur $y. */
    public function sousFace(float $y): float
    {
        return $this->sabliereAvant - $this->pente * $y;
    }

    /** Hauteur verticale d'un chevron. */
    public function chevronVertical(): float
    {
        return $this->chevron * $this->rampant();
    }

    /** Dessus de l'OSB du toit à la profondeur $y. */
    public function dessusToit(float $y): float
    {
        return $this->sousFace($y) + $this->chevronVertical() + self::OSB_TOIT;
    }

    /** Hauteur maximale au-dessus du sol. */
    public function hauteurMaximale(): int
    {
        return (int) round($this->parametres->n('plancher') + $this->dessusToit($this->toitAvant) + $this->releve);
    }

    /** Emprise au sol, bardage compris, en m². */
    public function emprise(): float
    {
        return 2 * $this->demiBardage * ($this->exterieurP + 2 * $this->peau) / 1e6;
    }

    public function diagonalePlots(): int
    {
        return (int) round(hypot(2 * $this->plotsX[0], $this->plotsY[\count($this->plotsY) - 1] - $this->plotsY[0]));
    }

    /** @return list<int> longueurs des montants latéraux, à l'axe, de l'avant vers l'arrière */
    public function longueursCote(): array
    {
        return array_map(fn (float $s): int => (int) round($this->sousFace(self::MONTANT + $s) - 90), $this->montantsCote);
    }

    public function longueurSolive(): int
    {
        $travee = $this->plotsY[1] - $this->plotsY[0];

        return null === $this->cuve ? (int) round($travee - 90) : $this->cuve->longueurSolive($travee);
    }

    /** Nombre de plots, ou de pieux sur une cuve. */
    public function appuis(): int
    {
        return \count($this->plotsX) * \count($this->plotsY);
    }

    /** Masse du toit chargé de neige, en tonnes. */
    public function masseToit(): float
    {
        return $this->surfaceToit() * ($this->chargeToit + $this->neige) * 102 / 1000;
    }

    public function surfaceToit(): float
    {
        return 2 * $this->demiToit * $this->longueurChevron / 1e6;
    }

    /**
     * Engins qui posent problème, dans l'ordre des réglages.
     *
     * @return list<array{cle: string, parametres: array<string, scalar>}> suffixes de `maison_patrimoine.abri.alertes.*`
     */
    public function alertes(): array
    {
        $alertes = [];
        $engins = $this->parametres->engins();
        $porte = $this->parametres->n('porte_largeur');
        foreach ($engins as $e) {
            if ($e['largeur'] + 100 > $porte) {
                $alertes[] = ['cle' => 'large', 'parametres' => ['engin' => $e['type'], 'largeur' => (int) $e['largeur'], 'porte' => (int) $porte]];
            }
            if ($e['longueur'] + 150 > $this->parametres->n('profondeur')) {
                $alertes[] = ['cle' => 'long', 'parametres' => ['engin' => $e['type'], 'longueur' => (int) $e['longueur'], 'profondeur' => (int) $e['longueur'] + 150]];
            }
        }
        $total = array_sum(array_column($engins, 'largeur')) + 100 * (\count($engins) + 1);
        if (\count($engins) > 1 && $total > $this->parametres->n('largeur')) {
            $alertes[] = ['cle' => 'serre', 'parametres' => ['largeur' => (int) $total]];
        } elseif (\count($engins) > 1 && $total - 100 > $porte) {
            $alertes[] = ['cle' => 'decaler', 'parametres' => ['porte' => (int) $porte]];
        }

        return $alertes;
    }

    /**
     * Liste de débit : pièce, quantité, longueur ; un groupe porte sa section et sa clé.
     *
     * @return list<array{groupe: string, section: string, pieces: list<array{cle: string, rang: ?int, quantite: int, longueur: int}>}>
     */
    public function debit(): array
    {
        $piece = static fn (string $cle, int $quantite, float $longueur, ?int $rang = null): array => ['cle' => $cle, 'rang' => $rang, 'quantite' => $quantite, 'longueur' => (int) round($longueur)];
        $travees = \count($this->plotsY) - 1;
        $longs = \count($this->montantsAvant) - 1;
        $entretoises = \count($this->chevrons) - 3;
        $murs = [
            $piece('lisse_basse_avant', 2, $this->trumeau), $piece('lisse_basse_arriere', 1, $this->exterieurL), $piece('lisse_basse_cote', 2, $this->parametres->n('profondeur')),
            $piece('sabliere', 4, 2 * $this->demiToit), $piece('lisse_rampante', 2, ceil($this->parametres->n('profondeur') * $this->rampant())),
            $piece('montant_avant', 2 * $longs, $this->sabliereAvant - 135), $piece('montant_court', 2, $this->porteHauteurBrute - 45),
            $piece('montant_arriere', \count($this->montantsArriere), $this->sabliereArriere - 135),
        ];
        foreach ($this->longueursCote() as $i => $longueur) {
            $murs[] = $piece('montant_cote', 2, $longueur, $i + 1);
        }

        $solives = $travees * (\count($this->solives) + 2);
        $plancher = ['groupe' => 'plancher', 'section' => '45×'.$this->poutre, 'pieces' => [
            $piece('poutre', 2 * \count($this->plotsY), $this->exterieurL), $piece('solive', $solives, $this->longueurSolive()),
        ]];
        if (null !== $k = $this->cuve) {
            // Sur la cuve : solives entre les ailes, doublées autour de la trappe ; les solives coupées reposent sur un chevêtre double.
            $coupees = \count($k->coupees);
            $plancher = ['groupe' => 'plancher', 'section' => '45×'.FondationsCuve::SOLIVE, 'pieces' => [
                $piece('solive', $solives - $coupees + 2, $this->longueurSolive()), $piece('solive_coupee', $coupees, $k->longueurCoupee($this->plotsY[$k->travee + 1])),
                $piece('chevetre', 2, 2 * $k->trappeX), $piece('fourrure', 2 * \count($this->plotsY), $this->exterieurL),
            ]];
        }

        return [
            $plancher,
            ['groupe' => 'rampe', 'section' => '45×145', 'pieces' => [$piece('lambourde', $this->lambourdes(), $this->rampe)]],
            ['groupe' => 'murs', 'section' => '45×95', 'pieces' => $murs],
            ['groupe' => 'linteau', 'section' => '45×'.$this->linteau, 'pieces' => [$piece('linteau', 2, $this->porteBrute + 90)]],
            ['groupe' => 'toit', 'section' => '45×'.$this->chevron, 'pieces' => [
                $piece('chevron', \count($this->chevrons), $this->longueurChevron),
                $piece('entretoise', 2 * $entretoises, $this->chevrons[2] - $this->chevrons[1] - 45), $piece('entretoise_rive', 4, $this->chevrons[1] - $this->chevrons[0] - 45),
            ]],
        ];
    }

    public function lambourdes(): int
    {
        return (int) ceil($this->porteBrute / 525) + 1;
    }

    /**
     * Fournitures hors bois de structure, arrondies au-dessus.
     *
     * @return array<string, array<string, array<string, float|int>>> groupe => article => valeurs du texte de quantité
     */
    public function fournitures(): array
    {
        $plots = \count($this->plotsX) * \count($this->plotsY);
        $l = $this->exterieurL / 1000;
        $p = $this->exterieurP / 1000;
        $avant = $this->sabliereAvant / 1000;
        $arriere = $this->sabliereArriere / 1000;
        $porte = $this->porteBrute * $this->porteHauteurBrute / 1e6;
        $vantailL = $this->parametres->n('porte_largeur') / 1000 / $this->vantaux;
        $vantailH = $this->parametres->n('porte_hauteur') / 1000;
        $murs = $l * ($avant + $arriere) + 2 * $p * (($avant + $arriere) / 2 + $this->chevronVertical() / 1000) - $porte;
        $facades = 2 * ($this->demiBardage / 500) * (($avant + $arriere) / 2 + .1) + 2 * ($p + .11) * (($avant + $arriere) / 2 + .1);
        $montants = 2 * \count($this->montantsAvant) + \count($this->montantsArriere) + 2 * \count($this->montantsCote);
        $toitL = 2 * $this->demiToit / 1000;
        $toitP = $this->longueurChevron / 1000;
        $gravierSol = ($l + .4) * ($p + .4);
        $gravierToit = (.2 * $toitL + .1 * ($toitL + 2 * ($toitP - .3))) * .08 * 1000;

        $fondations = [
            'beton_plots' => ['volume' => self::sup($plots * ($this->plot / 1000) ** 2 * ($this->parametres->n('fondation') + 50) / 1000, .1)],
            'beton_rampe' => ['volume' => self::sup(.06 * $this->porteBrute / 1000, .01)],
            'pieds' => ['nombre' => $plots], 'sabots' => ['nombre' => 2 * (\count($this->plotsY) - 1) * (\count($this->solives) + 2)],
            'gravier' => ['surface' => (int) ceil($gravierSol), 'volume' => self::sup($gravierSol * .1, .1)],
        ];
        $cuve = [];
        if (null !== $k = $this->cuve) {
            $fondations = [
                'pieux' => ['nombre' => $plots], 'ipe' => ['nombre' => \count($this->plotsY), 'hauteur' => $k->ipe, 'longueur' => (int) $k->longueurIpe, 'masse' => (int) round($k->masseIpe * $k->longueurIpe / 1000)],
                'platines' => ['nombre' => $plots, 'boulons' => 4 * $plots], 'beton_rampe' => $fondations['beton_rampe'],
                'sabots' => ['nombre' => 2 * ((\count($this->plotsY) - 1) * (\count($this->solives) + 2) - \count($k->coupees) + 2) + 2], 'gravier' => $fondations['gravier'],
            ];
            $cuve = [
                'cuve' => ['longueur' => (int) $k->longueur, 'largeur' => (int) $k->largeur, 'hauteur' => (int) $k->hauteur],
                'fouille' => ['volume' => self::sup($k->volumeFouille(), 1)], 'gravier_cuve' => ['volume' => self::sup($k->volumeGravier(), 1)],
                'raccords' => [], 'trappe' => ['largeur' => (int) round(2 * $k->trappeX), 'longueur' => (int) round($k->trappeY2 - $k->trappeY1)],
            ];
        }
        $porteRenforcee = $this->parametres->renforce() ? [
            'tole' => ['nombre' => $this->vantaux, 'largeur' => (int) round($vantailL * 1000), 'hauteur' => (int) round($vantailH * 1000)],
        ] + (2 === $this->vantaux ? ['battue' => ['longueur' => (int) round($vantailH * 1000)], 'verrous' => ['nombre' => 2]] : []) : [];

        return array_filter([
            'fondations' => $fondations,
            'cuve' => $cuve,
            'panneaux' => [
                'ctbx' => ['nombre' => (int) ceil($l * $p * 1.2 / 3.125)], 'osb_murs' => ['nombre' => (int) ceil($murs * 1.25 / 3.125), 'epaisseur' => $this->osbMurs], 'osb_toit' => ['nombre' => (int) ceil($this->surfaceToit() * 1.3 / 3.125)],
            ],
            'enveloppe' => [
                'pare_pluie' => ['surface' => (int) self::sup(($facades - $porte) * 1.4, 5)], 'tasseaux' => ['longueur' => (int) self::sup($montants * ($avant + $arriere) / 2 * 1.35, 5)],
                'bardage' => ['surface' => (int) ceil($facades * 1.15)], 'bandeaux' => ['longueur' => self::sup(2 * ($toitL + $toitP) * 1.03, .5)], 'grilles' => ['nombre' => 2],
            ],
            'porte' => [
                'dormant' => ['longueur' => self::sup((2 * $this->porteHauteurBrute + $this->porteBrute) / 1000, .1)],
                'cadres' => ['longueur' => (int) ceil($this->vantaux * (2 * ($vantailL + $vantailH) + hypot($vantailL, $vantailH)))],
                ...($this->parametres->renforce()
                    ? ['pentures_renforcees' => ['nombre' => 3 * $this->vantaux], 'serrure_3_points' => ['nombre' => 1]] + $porteRenforcee
                    : ['pentures' => ['nombre' => 3 * $this->vantaux], 'serrure' => ['nombre' => 1]]),
            ],
            'toiture' => [
                'epdm' => ['largeur' => self::sup($toitL + .65, .1), 'longueur' => self::sup($toitP + .65, .1)], 'geotextile' => ['surface' => (int) ceil($this->surfaceToit() * 1.08)],
                'drain' => ['surface' => (int) ceil($this->surfaceToit())], 'substrat' => ['volume' => self::sup($this->surfaceSedums() * $this->parametres->n('substrat') / 1000, .05)],
                'sedums' => ['surface' => (int) ceil($this->surfaceSedums())], 'gravier_toit' => ['litres' => (int) self::sup($gravierToit, 10), 'longueur' => self::sup($toitL, .1)],
                'gouttiere' => ['longueur' => self::sup($toitL + .1, .1), 'descente' => self::sup(($this->parametres->n('plancher') + $this->sousFace($this->toitArriere)) / 1000, .1)],
            ],
            'rampe' => ['lames' => ['nombre' => (int) ceil($this->rampe / 151), 'longueur' => (int) $this->porteBrute], 'seuil' => ['longueur' => (int) $this->porteBrute, 'epaisseur' => (int) $this->peau]],
            'surete' => $this->parametres->renforce() ? ['ancrages' => ['nombre' => 2]] : [],
        ]);
    }

    private function surfaceSedums(): float
    {
        return (2 * $this->demiToit - 200) * ($this->longueurChevron - 300) / 1e6;
    }

    /**
     * Chevrons tous les 400 environ, resserrés à 300 quand la portée l'exige.
     *
     * @return array{0: int, 1: array{portee: float, contrainte: float, limite: float, fleche: ?float, fleche_max: ?float}, 2: list<float>}
     */
    private function choisirChevron(): array
    {
        $portee = ($this->parametres->n('profondeur') + 100) / 1000;
        $appui = ($this->parametres->n('largeur') + self::MONTANT) / 2;
        foreach ([400, 300] as $ecart) {
            $axes = self::repartir(-$appui, $appui, $ecart);
            try {
                [$hauteur, $verification] = $this->choisir('chevron', 'profondeur', $portee, ($axes[1] - $axes[0]) / 1000, 45, 300);

                return [$hauteur, $verification, [-$this->demiToit + 22.5, ...$axes, $this->demiToit - 22.5]];
            } catch (PlanImpossible) {
                continue;
            }
        }

        throw new PlanImpossible('chevron', 'profondeur');
    }

    /** @return array{0: int, 1: array{portee: float, contrainte: float, limite: float, fleche: ?float, fleche_max: ?float}} */
    private function choisirLinteau(): array
    {
        return $this->choisir('linteau', 'porte_largeur', $this->porteBrute / 1000, $this->bandeAvant(), 90, 400);
    }

    /** Profondeur de toit portée par le mur avant, débord compris (m). */
    private function bandeAvant(): float
    {
        return ($this->parametres->n('profondeur') + 100) / 2000 + .45;
    }

    /**
     * Plus petite hauteur sur deux appuis qui respecte flexion et flèche finale.
     *
     * @return array{0: int, 1: array{portee: float, contrainte: float, limite: float, fleche: ?float, fleche_max: ?float}}
     */
    private function choisir(string $piece, string $champ, float $portee, float $bande, int $epaisseur, int $ratio): array
    {
        $charge = $this->chargeUltime() * $bande;
        foreach (self::HAUTEURS as $hauteur) {
            $module = $epaisseur * $hauteur ** 2 / 6;
            $contrainte = $charge * $portee ** 2 / 8 / $module * 1e6;
            $permanente = 1.35 * $this->chargeToit * $bande * $portee ** 2 / 8 / $module * 1e6;
            $fleche = 5 * ($portee * 1000) ** 4 / (384 * 11000 * $epaisseur * $hauteur ** 3 / 12) * $bande * ($this->chargeToit * 1.8 + $this->neige);
            $maximum = $portee * 1000 / $ratio;
            if ($contrainte <= self::FLEXION_ABRITEE && $permanente <= self::FLEXION_ABRITEE * .75 && $fleche <= $maximum) {
                return [$hauteur, ['portee' => $portee, 'contrainte' => $contrainte, 'limite' => self::FLEXION_ABRITEE, 'fleche' => $fleche, 'fleche_max' => $maximum]];
            }
        }

        throw new PlanImpossible($piece, $champ);
    }

    /** @return array{0: int, 1: array{portee: float, contrainte: float, limite: float, fleche: ?float, fleche_max: ?float}} */
    private function choisirPoutre(): array
    {
        $portee = ($this->plotsX[1] - $this->plotsX[0]) / 1000;
        $travee = ($this->plotsY[1] - $this->plotsY[0]) / 1000;
        $sol = 1.35 * .4 + 1.5 * 2.5;
        $rive = $sol * $travee / 2 + .8;
        // Mur arrière : charge répartie ; poutres intermédiaires : plancher seul.
        $repartie = max($this->chargeUltime() * ($this->bandeAvant() - .1) + $rive, $sol * $travee);
        $moment = $repartie * $portee ** 2 / 8;
        // Mur avant : le linteau appuie sur les montants de la porte, entre deux plots ; la continuité est prise à 0,85.
        $pose = $this->porteBrute / 2000 + .0225;
        $x = fmod($pose - $this->plotsX[0] / 1000, $portee);
        $a = min($x, $portee - $x);
        $b = $portee - $a;
        $poids = $this->chargeUltime() * $this->bandeAvant();
        $momentPorte = .85 * ($poids * $this->porteBrute / 2000 * $a * $b / $portee + $rive * $a * $b / 2 + $poids * ($this->trumeau / 1000) ** 2 / (2 * $portee) * $b / 2);
        foreach (self::HAUTEURS as $hauteur) {
            $contrainte = max($moment, $momentPorte) / (90 * $hauteur ** 2 / 6) * 1e6;
            $cisaillement = 1.5 * 1.25 * $repartie * $portee / 2 * 1000 / (90 * $hauteur * .67);
            if ($contrainte <= self::FLEXION_DEHORS && $cisaillement <= self::CISAILLEMENT_DEHORS) {
                return [$hauteur, ['portee' => $portee, 'contrainte' => $contrainte, 'limite' => self::FLEXION_DEHORS, 'fleche' => null, 'fleche_max' => null]];
            }
        }

        throw new PlanImpossible('poutre', 'profondeur');
    }

    /** @return array{0: int, 1: float} côté du plot le plus chargé, pression sur le sol (kPa) */
    private function choisirPlot(): array
    {
        $portee = ($this->plotsX[1] - $this->plotsX[0]) / 1000;
        $travee = ($this->plotsY[1] - $this->plotsY[0]) / 1000;
        $charge = 1.25 * $portee * max(($this->chargeToit + $this->neige) * ($this->bandeAvant() - .1) + 2.9 * $travee / 2 + .6, 2.9 * $travee);
        foreach ([400, 500, 600] as $cote) {
            $surface = ($cote / 1000) ** 2;
            $pression = $charge / $surface + 24 * ($this->parametres->n('fondation') + 50) / 1000;
            if ($pression <= self::PRESSION_SOL) {
                return [$cote, $pression];
            }
        }

        throw new PlanImpossible('plot', 'neige');
    }

    private function chargeUltime(): float
    {
        return 1.35 * $this->chargeToit + 1.5 * $this->neige;
    }

    /** @return list<float> positions régulières, écart maximal donné, bouts compris */
    private static function repartir(float $debut, float $fin, float $ecart): array
    {
        $nombre = max(1, (int) ceil(($fin - $debut) / $ecart));

        return array_map(static fn (int $i): float => $debut + ($fin - $debut) * $i / $nombre, range(0, $nombre));
    }

    /** Arrondi au multiple supérieur. */
    private static function sup(float $valeur, float $pas): float
    {
        return round(ceil(round($valeur / $pas, 6)) * $pas, 3);
    }
}
