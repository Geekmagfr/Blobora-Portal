<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/** Planches 5 à 7 : ossature des murs, toiture végétalisée, liste de débit et montage. */
final class PlanchesConstruction extends OutilsAbri
{
    private const M = CalculAbri::MONTANT;


    public function murs(): Feuille
    {
        $c = $this->c;
        $f = $this->feuille('murs');
        [$hx, $hr, $haut, $brute] = [$c->demiOssature, $c->demiToit, $c->sabliereAvant, $c->porteBrute / 2];
        $face = [-$hr, 0, $hr, $haut];
        $cote = [0, 0, $this->profondeur, $haut];
        $echelle = max(VuePlan::dans($f, [33, 169, 178, 264], $face, 25)->echelle, VuePlan::dans($f, [216, 169, 344, 264], $cote, 25)->echelle);

        $v = VuePlan::dans($f, [33, 169, 178, 264], $face, $echelle);
        $this->titre($f, 20, 281, 'murs.avant', $v);
        foreach ([-1, 1] as $s) {
            $v->rect($s * $brute, 0, $s * $hx, 45, self::BOIS_COUPE, .2);
            $v->rect($s * $brute, 45, $s * ($brute + 45), $c->porteHauteurBrute, self::BOIS, .2);
            foreach (\array_slice($c->montantsAvant, 1) as $x) {
                $v->rect($s * $x - 22.5, 45, $s * $x + 22.5, $haut - 90, self::BOIS, .2);
            }
        }
        $v->rect(-$hr, $haut - 45, $hr, $haut, self::BOIS_COUPE, .2);
        $v->rect(-$hr, $haut - 90, $hr, $haut - 45, self::BOIS_COUPE, .2);
        $v->rect(-$brute - 45, $c->porteHauteurBrute, $brute + 45, $c->porteHauteurBrute + $c->linteau, self::BOIS_COUPE, .2);
        $longueur = fn (float $valeur): string => self::mm($valeur);
        $corps = min(2.8, 2.8 * $c->porteBrute / 1500);
        $v->texte(0, $c->porteHauteurBrute + 70, $this->t('murs.linteau', ['section' => $c->linteau, 'longueur' => $longueur($c->porteBrute + 90)]), $corps);
        $v->texte(0, $c->porteHauteurBrute * .56, $this->t('murs.ouverture', ['largeur' => $longueur($c->porteBrute), 'hauteur' => $longueur($c->porteHauteurBrute)]), $corps * 1.1, true);
        $v->feuille->texte($v->x(0), $v->y($c->porteHauteurBrute * .56) - 6, $this->t('murs.passage', ['largeur' => $longueur($this->p->n('porte_largeur')), 'hauteur' => $longueur($this->p->n('porte_hauteur'))]), $corps * .85, false, 'centre');
        $v->coteH([-$hx, -$brute, $brute, $hx], $v->y(0) - 6, 0);
        $v->coteH([-$hx, $hx], $v->y(0) - 11, 0);
        $sablieres = [$this->t('murs.sablieres', ['longueur' => $longueur(2 * $hr)])];
        $v->coteH([-$hr, $hr], $v->y($haut) + 5, $haut, $sablieres);
        $v->coteV([0, 45, $c->porteHauteurBrute, $c->porteHauteurBrute + $c->linteau, $haut], $v->x(-$hr) - 4.5, -$hx);
        $v->coteV([0, $haut], $v->x(-$hr) - 10, -$hx);
        $x = $v->x($hr) + 5;
        $angle = $c->montantsAvant[\count($c->montantsAvant) - 1];
        $v->repere($c->montantsAvant[0], 1500, $x, $v->y(1750), $this->t('murs.court', ['longueur' => $longueur($c->porteHauteurBrute - 45)]));
        $v->repere($c->montantsAvant[1], 1300, $x, $v->y(1400), $this->t('murs.long', ['longueur' => $longueur($haut - 135)]));
        $v->repere($angle, 900, $x, $v->y(1050), $this->t('murs.montant', ['longueur' => $longueur($haut - 135)]));

        $zar = $c->sabliereArriere;
        $v = VuePlan::dans($f, [33, 43, 178, 138], $face, $echelle);
        $this->titre($f, 20, 150, 'murs.arriere', $v);
        $v->rect(-$hx, 0, $hx, 45, self::BOIS_COUPE, .2);
        $v->rect(-$hr, $zar - 45, $hr, $zar, self::BOIS_COUPE, .2);
        $v->rect(-$hr, $zar - 90, $hr, $zar - 45, self::BOIS_COUPE, .2);
        foreach ($c->montantsArriere as $x) {
            $v->rect($x - 22.5, 45, $x + 22.5, $zar - 90, self::BOIS, .2);
        }
        $v->coteH([-$hx, ...\array_slice($c->montantsArriere, 1, -1), $hx], $v->y(0) - 6, 0);
        $v->coteH([-$hx, $hx], $v->y(0) - 11, 0);
        $v->coteH([-$hr, $hr], $v->y($zar) + 5, $zar, $sablieres);
        $v->coteV([0, 45, $zar - 90, $zar], $v->x(-$hr) - 4.5, -$hx);
        $v->coteV([0, $zar], $v->x(-$hr) - 10, -$hx);

        $this->murLateral($f, 1, [216, 169, 344, 264], $cote, $echelle, 'murs.droit', 281);
        $this->murLateral($f, -1, [216, 43, 344, 138], $cote, $echelle, 'murs.gauche', 150);
        $valeurs = [
            'angle' => self::nombre(rad2deg(atan($c->pente))), 'longueur' => $longueur($c->exterieurL), 'cote' => $longueur($this->profondeur), 'depasse' => $longueur($hr - $hx),
        ];
        $y = $this->note($f, 357, 281, 51, 'murs.lire', 4, 2.7, $valeurs);
        $this->note($f, 357, $y - 4, 51, 'murs.assemblage', 5, 2.7, $valeurs);

        return $f;
    }

    public function toiture(): Feuille
    {
        $c = $this->c;
        $f = $this->feuille('toiture');
        [$hx, $hr, $ext, $ya, $yr] = [$c->demiOssature, $c->demiToit, $c->exterieurP, $c->toitAvant, $c->toitArriere];
        $demi = $this->largeur / 2;
        $v = VuePlan::dans($f, [23, 95.5, 173, 251], [-$hr - 22, $ya - 22, $hr + 22, $yr + 22], 25);
        $this->titre($f, 20, 281, 'toiture.charpente', $v);
        $v->poly([[-$hx, 0], [$hx, 0], [$hx, $ext], [-$hx, $ext]], null, .15, Feuille::GRIS, self::TIRETS);
        $v->poly([[-$demi, self::M], [$demi, self::M], [$demi, self::M + $this->profondeur], [-$demi, self::M + $this->profondeur]], null, .15, Feuille::GRIS, self::TIRETS);
        $v->rect(-$hr, 0, $hr, self::M, '#f7ecd6', .15);
        $v->rect(-$hr, $this->profondeur + self::M, $hr, $ext, '#f7ecd6', .15);
        foreach ($c->chevrons as $x) {
            $v->rect($x - 22.5, $ya, $x + 22.5, $yr, self::BOIS, .22);
        }
        for ($i = 0; $i < \count($c->chevrons) - 1; ++$i) {
            foreach ([25, $ext - 70] as $y) {
                $v->rect($c->chevrons[$i] + 22.5, $y, $c->chevrons[$i + 1] - 22.5, $y + 45, self::BOIS_COUPE, .15);
            }
        }
        $v->rect(-$hr, $ya - 22, $hr, $ya, self::BOIS_COUPE, .2);
        $v->rect(-$hr, $yr, $hr, $yr + 22, self::BOIS_COUPE, .2);
        foreach ([-1, 1] as $s) {
            $v->rect($s * $hr, $ya - 22, $s * ($hr + 22), $yr + 22, self::BOIS_COUPE, .2);
        }
        $v->coteH($c->chevrons, $v->y($yr) + 6.5, $yr + 22, [], 2.4);
        $v->coteH([-$hr, $hr], $v->y($yr) + 12, $yr + 22, [$this->t('cote.hors_chevrons', ['valeur' => self::mm(2 * $hr)])]);
        $v->coteV([$ya, 0, $ext, $yr], $v->x(-$hr) - 5, -$hr - 22);
        $v->coteV([$ya, $yr], $v->x(-$hr) - 10.5, -$hr - 22);
        $f->texte($v->x(0), $v->y($ya) - 6, $this->t('toiture.point_haut'), 3, true, 'centre');
        [$x, $y] = [$v->x(($c->chevrons[4] + $c->chevrons[5]) / 2), $v->y($ext * .72)];
        $f->ligne($x, $y, $x, $y + 16, .5, Feuille::ROUGE);
        $f->polygone([[$x - 1.2, $y + 16], [$x + 1.2, $y + 16], [$x, $y + 20]], Feuille::ROUGE, .1, Feuille::ROUGE);
        $f->texte($x + 4, $y + 3, self::nombre($this->p->n('pente')).' %', 3, true, 'gauche', Feuille::ROUGE, 90);

        $entretoises = $c->debit()[4]['pieces'];
        $valeurs = [
            'chevrons' => \count($c->chevrons), 'section' => $c->chevron, 'longueur' => self::mm($c->longueurChevron), 'barre' => self::nombre(ceil($c->longueurChevron / 500 + .05) / 2, 2),
            'entaille' => self::nombre($c->pente * self::M), 'entretoises' => $entretoises[1]['quantite'], 'entre' => $entretoises[1]['longueur'], 'rive' => $entretoises[2]['longueur'],
            'vegetal' => self::nombre(36 + 1.4 * $this->p->n('substrat'), 0), 'neige' => self::nombre($this->p->n('neige'), 0), 'substrat' => self::nombre($this->p->n('substrat'), 0),
            'releve' => $c->releve, 'cornieres' => self::nombre($this->p->n('substrat') + 50, 0), 'pente' => self::nombre($this->p->n('pente')),
            'epdm_l' => self::nombre($c->fournitures()['toiture']['epdm']['largeur'], 2), 'epdm_p' => self::nombre($c->fournitures()['toiture']['epdm']['longueur'], 2),
            'osb' => $c->osbMurs,
        ];
        $y = $this->note($f, 20, 83, 160, 'toiture.notes', 4, 2.7, $valeurs);
        $this->note($f, 20, $y - 2, 160, 'toiture.charges', 2, 2.7, $valeurs);
        $this->riveAvant($f, $valeurs);
        $this->egout($f, $valeurs);
        $points = $this->points('toiture.points', 6, $valeurs);
        if ($this->p->n('pente') > 10) {
            $points[3] = $this->t('toiture.points.glissement', $valeurs);
        }
        $f->notes(369, 281, 40, $this->t('toiture.points.titre'), $points, 2.7);

        return $f;
    }

    public function debit(): Feuille
    {
        $c = $this->c;
        $f = $this->feuille('debit');
        $this->titre($f, 20, 281, 'debit.bois');
        $lignes = $totaux = [];
        foreach ($c->debit() as $groupe) {
            $lignes[] = [$this->t('debit.groupes.'.$groupe['groupe'], ['section' => $groupe['section']])];
            foreach ($groupe['pieces'] as $piece) {
                $total = $piece['quantite'] * $piece['longueur'] / 1000;
                $totaux[$groupe['section']] = ($totaux[$groupe['section']] ?? 0) + $total;
                $lignes[] = [$this->t('debit.pieces.'.$piece['cle'], ['rang' => (int) $piece['rang']]), (string) $piece['quantite'], (string) $piece['longueur'], number_format($total, 1, ',', '')];
            }
        }
        $y = $f->tableau(20, 274, [62, 14, 20, 20], [$this->t('debit.entete.piece'), $this->t('debit.entete.quantite'), $this->t('debit.entete.longueur'), $this->t('debit.entete.total')], $lignes);
        ksort($totaux);
        $resume = implode(' ; ', array_map(static fn (string $section, float $total): string => $section.' : '.number_format($total, 0, ',', '').' m', array_keys($totaux), $totaux));
        $f->paragraphe(20, $y - 2, $this->t('debit.totaux', ['totaux' => $resume]), 116, 2.7, true);

        $this->titre($f, 150, 281, 'debit.fournitures');
        $lignes = [];
        foreach ($c->fournitures() as $groupe => $articles) {
            $lignes[] = [$this->t('fournitures.groupes.'.$groupe)];
            foreach ($articles as $article => $valeurs) {
                $parametres = array_map(static fn (float|int $n): string => ParametresAbri::ecrire($n, 2), $valeurs) + [
                    'plots' => $c->appuis(), 'poutre' => $c->poutre, 'solive' => null === $c->cuve ? $c->poutre : FondationsCuve::SOLIVE, 'brute' => self::nombre($c->porteBrute / 1000, 2), 'substrat' => self::nombre($this->p->n('substrat'), 0),
                    'hauteur' => self::nombre($c->porteHauteurBrute / 1000, 2),
                ];
                $lignes[] = [$this->t('fournitures.'.$article.'.nom', $parametres), $this->t('fournitures.'.$article.'.quantite', $parametres)];
            }
        }
        $f->tableau(150, 274, [76, 34], [$this->t('debit.entete.article'), $this->t('debit.entete.quantite_longue')], $lignes);

        $valeurs = ['diagonale' => $c->diagonalePlots(), 'plots' => $c->appuis()];
        $montage = $this->points('debit.montage', 8, $valeurs);
        if (null !== $c->cuve) {
            array_splice($montage, 0, 2, $this->points('debit.montage_cuve', 2, $valeurs));
        }
        $y = $f->notes(275, 281, 132, $this->t('debit.montage.titre'), $montage, 2.8);
        $this->titre($f, 275, $y - 3, null === $c->cuve ? 'debit.verification' : 'debit.verification_cuve');
        $lignes = [];
        foreach ($c->verifications as $piece => $r) {
            $section = ['chevron' => '45×'.$c->chevron, 'linteau' => '2 × 45×'.$c->linteau, 'poutre' => '2 × 45×'.$c->poutre, 'ipe' => (string) $c->poutre][$piece];
            $lignes[] = [$this->t('debit.verifications.'.$piece, ['section' => $section, 'portee' => number_format($r['portee'], 2, ',', '')]), number_format($r['contrainte'], 1, ',', ''), number_format($r['limite'], 1, ',', ''),
                null === $r['fleche'] || null === $r['fleche_max'] ? '–' : $this->t('debit.fleche', ['valeur' => number_format($r['fleche'], 1, ',', ''), 'maximum' => number_format($r['fleche_max'], 1, ',', '')])];
        }
        $y = $f->tableau(275, $y - 10, [52, 26, 26, 28], [$this->t('debit.entete.piece'), $this->t('debit.entete.flexion'), $this->t('debit.entete.limite'), $this->t('debit.entete.fleche')], $lignes);
        $f->paragraphe(275, $y - 1, $this->t(null === $c->cuve ? 'debit.avertissement' : 'debit.avertissement_cuve', [
            'neige' => self::nombre($this->p->n('neige'), 0), 'masse' => self::nombre($c->masseToit()), 'plot' => $c->plot, 'pression' => self::nombre($c->pressionSol, 0),
            'charge' => self::nombre($c->cuve->chargePieu ?? 0),
        ]), 132, 2.8, true, Feuille::ROUGE);

        return $f;
    }

    /**
     * @param array{0: float, 1: float, 2: float, 3: float} $cadre
     * @param array{0: float, 1: float, 2: float, 3: float} $etendue
     */
    private function murLateral(Feuille $f, int $m, array $cadre, array $etendue, int $echelle, string $titre, float $yTitre): void
    {
        $c = $this->c;
        $long = $this->profondeur;
        $v = VuePlan::dans($f, $cadre, $etendue, $echelle);
        $this->titre($f, 215, $yTitre, $titre, $v);
        $x = static fn (float $s): float => $m > 0 ? $s : $long - $s;
        $g = static fn (float $s): float => $c->sousFace(self::M + $s);
        $v->rect(0, 0, $long, 45, self::BOIS_COUPE, .2);
        $v->poly([[$x(0), $g(0) - 45], [$x($long), $g($long) - 45], [$x($long), $g($long)], [$x(0), $g(0)]], self::BOIS_COUPE, .2);
        $longueurs = $c->longueursCote();
        foreach ($c->montantsCote as $i => $s) {
            [$a, $b] = [$s - 22.5, $s + 22.5];
            $v->poly([[$x($a), 45], [$x($b), 45], [$x($b), $g($b) - 45], [$x($a), $g($a) - 45]], self::BOIS, .2);
            $v->feuille->texte($v->x($x($s)) + ($x($s) < $long - 100 ? 3.4 : -2), $v->y(900), (string) $longueurs[$i], 2.8, false, 'gauche', Feuille::ENCRE, 90);
        }
        $v->coteH(array_map($x, [0, ...\array_slice($c->montantsCote, 1, -1), $long]), $v->y(0) - 6, 0);
        $v->coteH([0, $long], $v->y(0) - 11, 0);
        $v->coteV([0, $g(0)], $v->x($x(0)) - $m * 6, $x(0), [self::mm(floor($g(0)))]);
        $v->coteV([0, $g($long)], $v->x($x($long)) + $m * 6, $x($long), [self::mm(floor($g($long)))]);
        $v->texte($x(200), $g(0) + 90, $this->t('avant'), 2.6, true);
        $v->texte($x($long - 200), $g($long) + 90, $this->t('arriere'), 2.6, true);
        $v->texte($long / 2, $g($long / 2) + 100, $this->t('murs.lisse_haute', ['longueur' => self::mm(ceil($long * $c->rampant()))]), 2.6);
    }

    /** Couches du toit entre deux profondeurs ; le gravier borde la rive. */
    private function couches(VuePlan $v, float $y1, float $y2, bool $avant): void
    {
        $c = $this->c;
        $bande = static fn (float $o1, float $o2, float $a, float $b, string $fond, float $trait = .15) => $v->poly([[$a, $c->sousFace($a) + $o1], [$b, $c->sousFace($b) + $o1], [$b, $c->sousFace($b) + $o2], [$a, $c->sousFace($a) + $o2]], $fond, $trait);
        $t = $c->chevronVertical() + CalculAbri::OSB_TOIT;
        $s = $this->p->n('substrat');
        $bande(0, $c->chevronVertical(), $y1, $y2, self::BOIS, .3);
        $bande($c->chevronVertical(), $t, $y1, $y2, self::PANNEAU, .25);
        $bande($t, $t + 4, $y1, $y2, self::NOIR, .05);
        $bande($t + 4, $t + 27, $y1, $y2, '#c9d3d6');
        [$g1, $g2] = $avant ? [$y1 + 100, $y2] : [$y1, $y2 - 200];
        if ($avant) {
            $bande($t + 27, $t + 40 + $s, $y1, $y1 + 98, '#e4e7e8');
            $bande($t + 4, $t + 50 + $s, $y1 + 97, $y1 + 102, Feuille::GRIS, .05);
        } else {
            $bande($t + 27, $t + 40 + $s, $y2 - 200, $y2 - 8, '#e4e7e8');
            $bande($t + 4, $t + 50 + $s, $y2 - 203, $y2 - 198, Feuille::GRIS, .05);
        }
        $bande($t + 27, $t + 27 + $s, $g1, $g2, self::SUBSTRAT);
        $bande($t + 27 + $s, $t + 48 + $s, $g1, $g2, self::VEGETAL);
        self::plantes($v, $g1 + 6, $g2 - 6, static fn (float $x): float => $c->sousFace($x) + $t + 45 + $s, 8, 12, 34);
    }

    /** @param array<string, scalar> $valeurs */
    private function riveAvant(Feuille $f, array $valeurs): void
    {
        $c = $this->c;
        [$ya, $haut] = [$c->toitAvant, $c->sabliereAvant];
        $sommet = $c->dessusToit($ya) + $c->releve + 5;
        $v = VuePlan::dans($f, [207, 160, 305, 276], [$ya - 32, $haut - 150, 95, $sommet]);
        $this->titre($f, 205, 281, 'toiture.rive', $v);
        $this->couches($v, $ya, self::M, true);
        $v->rect($ya - 22, $c->sousFace($ya) - 15, $ya, $c->dessusToit($ya) + $c->releve, self::BOIS_COUPE, .3);
        $v->ligne($ya + 2, $c->dessusToit($ya), $ya + 2, $c->dessusToit($ya) + $c->releve, .7, self::NOIR);
        $v->rect($ya - 32, $sommet - 5, $ya + 14, $sommet, Feuille::GRIS, .2);
        $v->rect(0, $haut - 45, self::M, $haut, self::BOIS_COUPE);
        $v->rect(0, $haut - 90, self::M, $haut - 45, self::BOIS_COUPE);
        $v->rect(0, $haut - 140, self::M, $haut - 90, self::BOIS_COUPE);
        $v->rect(-12, $haut - 140, 0, $c->sousFace(-6), self::PANNEAU);
        $v->rect(-34, $haut - 140, -12, $c->sousFace(-30), self::BLANC, .12);
        $v->rect(-$this->peau, $haut - 140, -34, $c->sousFace(-$this->peau), self::BARDAGE);
        $t = $c->chevronVertical() + CalculAbri::OSB_TOIT;
        $s = $this->p->n('substrat');
        $reperes = [
            'releve' => [$ya + 2, $c->dessusToit($ya) + $c->releve - 30, 274], 'gravier' => [$ya + 50, $c->sousFace($ya + 50) + $t + $s + 20, 267], 'sedums' => [-60, $c->sousFace(-60) + $t + 37 + $s, 260],
            'substrat' => [-20, $c->sousFace(-20) + $t + 27 + $s / 2, 253], 'drain' => [20, $c->sousFace(20) + $t + 15, 246], 'epdm' => [50, $c->sousFace(50) + $t + 2, 239],
            'osb' => [70, $c->sousFace(70) + $c->chevronVertical() + 9, 232], 'chevron' => [80, $c->sousFace(80) + 90, 222], 'sabliere' => [60, $haut - 65, 194], 'paroi' => [-45, $haut - 110, 186],
        ];
        foreach ($reperes as $cle => [$x, $z, $y]) {
            $v->repere($x, $z, 312, $y, $this->t('toiture.reperes.'.$cle, $valeurs));
        }
        $v->coteH([$ya, -$this->peau], $v->y($haut - 145), null);
    }

    /** @param array<string, scalar> $valeurs */
    private function egout(Feuille $f, array $valeurs): void
    {
        $c = $this->c;
        [$yr, $ext, $zar, $dessus] = [$c->toitArriere, $c->exterieurP, $c->sabliereArriere, $c->dessusToit($c->toitArriere)];
        $s = $this->p->n('substrat');
        $v = VuePlan::dans($f, [207, 38, 322, 147], [$ext - 160, $zar - 175, $yr + 150, $c->dessusToit($ext - 160) + $s + 85]);
        $this->titre($f, 205, 153, 'toiture.egout', $v);
        $this->couches($v, $ext - 160, $yr, false);
        $v->rect($yr, $c->sousFace($yr) - 10, $yr + 22, $dessus - 5, self::BOIS_COUPE, .3);
        $v->poly([[$yr - 8, $dessus + 2], [$yr + 34, $dessus - 2], [$yr + 34, $dessus - 25], [$yr + 31, $dessus - 25], [$yr + 31, $dessus - 5], [$yr - 8, $dessus - 1]], self::NOIR, .1);
        $v->rect($yr - 8, $dessus + 4, $yr - 3, $dessus + 50 + $s, Feuille::GRIS, .1);
        [$gx, $gz] = [$yr + 84, $dessus - 45];
        $gouttiere = [];
        for ($degres = 180; $degres <= 360; $degres += 10) {
            $gouttiere[] = [$gx + 60 * cos(deg2rad($degres)), $gz + 60 * sin(deg2rad($degres))];
        }
        $v->poly($gouttiere, '#d9e6ec', .6, Feuille::GRIS, [], false);
        $interieur = self::M + $this->profondeur;
        $v->rect($interieur, $zar - 45, $ext, $zar, self::BOIS_COUPE);
        $v->rect($interieur, $zar - 90, $ext, $zar - 45, self::BOIS_COUPE);
        $v->rect($interieur, $zar - 160, $ext, $zar - 90, self::BOIS);
        $v->rect($ext, $zar - 160, $ext + 12, $c->sousFace($ext + 6), self::PANNEAU);
        $v->rect($ext + 12, $zar - 160, $ext + 34, $c->sousFace($ext + 25), self::BLANC, .12);
        $v->rect($ext + 34, $zar - 160, $ext + $this->peau, $c->sousFace($ext + 45), self::BARDAGE);
        $t = $c->chevronVertical() + CalculAbri::OSB_TOIT;
        $reperes = [
            'corniere' => [$yr - 5, $dessus + 35 + $s, 165], 'gravier_egout' => [$yr - 100, $c->sousFace($yr - 100) + $t + $s + 5, 157], 'bande' => [$yr + 20, $dessus - 1, 149],
            'gouttiere' => [$gx + 50, $gz - 30, $v->y($gz - 30) - 5], 'bandeau' => [$yr + 11, $c->sousFace($yr) + 40, $v->y($c->sousFace($yr) + 40) - 8], 'sabliere' => [$ext - 40, $zar - 65, $v->y($zar - 65) - 8],
        ];
        foreach ($reperes as $cle => [$x, $z, $y]) {
            $v->repere($x, $z, 323, $y, $this->t('toiture.reperes.'.$cle, $valeurs));
        }
        $v->coteH([$ext + $this->peau, $yr], $v->y($zar - 170), $zar - 150);
    }
}
