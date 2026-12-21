<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/** Planches 1 à 4 : vue en plan, fondations et plancher, façades, coupe. */
final class PlanchesOuvrage extends OutilsAbri
{
    private const M = CalculAbri::MONTANT;


    public function plan(): Feuille
    {
        $c = $this->c;
        $f = $this->feuille('plan');
        [$hx, $hb, $hr, $ext] = [$c->demiOssature, $c->demiBardage, $c->demiToit, $c->exterieurP];
        $demi = $this->largeur / 2;
        $brute = $c->porteBrute / 2;
        $libre = $this->p->n('porte_largeur') / 2;
        $bas = -$this->peau - $c->rampe;
        $v = VuePlan::dans($f, [40, 26, 236, 265], [-$hr, $bas, $hr, $c->toitArriere], 25);
        $this->titre($f, 20, 281, 'plan.titre', $v);
        $v->poly([[-$hr, $c->toitAvant], [$hr, $c->toitAvant], [$hr, $c->toitArriere], [-$hr, $c->toitArriere]], null, .25, self::FEUILLAGE, [3, 1.5]);
        $v->rect(-$brute, $bas, $brute, -$this->peau, self::CLAIR);
        for ($y = $bas; $y < -$this->peau - 10; $y += 151) {
            $v->ligne(-$brute, $y, $brute, $y, .1, Feuille::GRIS);
        }
        $v->rect(-$hb, -$this->peau, $hb, $ext + $this->peau, self::BARDAGE);
        $v->rect(-$hx, 0, $hx, $ext, self::PANNEAU, .15);
        $v->rect(-$demi, self::M, $demi, self::M + $this->profondeur, self::BLANC, .35);
        $v->rect(-$brute, -$this->peau, $brute, self::M, self::BLANC, .2);
        if (null !== $k = $c->cuve) {
            $v->poly([[-$k->largeur / 2, $k->y1], [$k->largeur / 2, $k->y1], [$k->largeur / 2, $k->y2], [-$k->largeur / 2, $k->y2]], null, .3, self::ARRIVEE, [2.5, 1.2]);
            $v->rect(-$k->trappeX, $k->trappeY1, $k->trappeX, $k->trappeY2, null, .35, Feuille::ROUGE);
            $v->cercle(0, $k->regardY, $k->regardRayon, null, .2);
        }
        foreach ([-1, 1] as $s) {
            $v->rect($s * $libre, -$this->peau, $s * $brute, self::M, self::BOIS_COUPE);
            foreach ($c->montantsAvant as $x) {
                $v->rect($s * $x - 22.5, 0, $s * $x + 22.5, self::M, self::BOIS_COUPE, .15);
            }
            foreach ($c->montantsCote as $q) {
                $v->rect($s * $demi, self::M + $q - 22.5, $s * $hx, self::M + $q + 22.5, self::BOIS_COUPE, .15);
            }
            if (2 === $c->vantaux || 1 === $s) {
                $this->vantail($v, $s * $libre, 2 === $c->vantaux ? $libre : 2 * $libre, $s);
            }
        }
        foreach ($c->montantsArriere as $x) {
            $v->rect($x - 22.5, $this->profondeur + self::M, $x + 22.5, $ext, self::BOIS_COUPE, .15);
        }
        $this->engins($v, 2 * $libre);

        $interieur = fn (float $valeur): string => $this->t('cote.interieur', ['valeur' => self::mm($valeur)]);
        $v->coteH([-$demi, $demi], $v->y(self::M + $this->profondeur - 110), null, [$interieur($this->largeur)], 3.2);
        $v->coteV([self::M, self::M + $this->profondeur], $v->x(-$demi + 150), null, [$interieur($this->profondeur)], 3.2);
        $horsBardage = fn (float $valeur): string => $this->t('cote.hors_bardage', ['valeur' => self::mm($valeur)]);
        $horsToit = fn (float $valeur): string => $this->t('cote.hors_toiture', ['valeur' => self::mm($valeur)]);
        $v->coteH([-$hr, -$hb, $hb, $hr], $v->y($c->toitArriere) + 6, $c->toitArriere, ['150', $horsBardage(2 * $hb), '150']);
        $v->coteH([-$hr, $hr], $v->y($c->toitArriere) + 12, $c->toitArriere, [$horsToit(2 * $hr)]);
        $v->coteV([$c->toitAvant, -$this->peau, $ext + $this->peau, $c->toitArriere], $v->x(-$hr) - 6, -$hr, ['300', $horsBardage($ext + 2 * $this->peau), '200']);
        $v->coteV([$c->toitAvant, $c->toitArriere], $v->x(-$hr) - 12, -$hr, [$horsToit($c->toitArriere - $c->toitAvant)]);
        $v->coteV([$bas, -$this->peau], $v->x(-$hr) - 6, -$brute, [$this->t('cote.rampe', ['valeur' => self::mm($c->rampe)])]);
        $milieu = $v->y(-$this->peau - $c->rampe * .55);
        $x = $v->x(0);
        $f->rectangle($x - 19, $milieu + 7, $x + 19, $milieu + 12.5, self::CLAIR, 0);
        $v->coteH([-$libre, $libre], $milieu + 7.5, null, [$this->t('cote.passage', ['valeur' => self::mm(2 * $libre)])], 3.2);
        $f->rectangle($x - 14, $milieu - 6.5, $x + 14, $milieu - 1, self::CLAIR, 0);
        $f->texte($x, $milieu - 5, $this->t('rampe_pente', ['pente' => self::nombre($this->p->n('rampe_pente'))]), 3, true, 'centre');
        $f->ligne($x, $milieu - 30, $x, $milieu - 10, .4);
        $f->polygone([[$x - 1.2, $milieu - 11.5], [$x + 1.2, $milieu - 11.5], [$x, $milieu - 8.5]], Feuille::ENCRE, .1);
        foreach ([21.0, 284.0] as $y) {
            $f->texte($x + 3, $y, 'A', 4, true, 'gauche', Feuille::ROUGE);
            $f->ligne($x, $y, $x, $y + 3.5, .6, Feuille::ROUGE);
        }
        $droite = min(236, $v->x($hr) + 12);
        $v->repere($libre * 1.35, -$this->peau - 20, $droite, $v->y($c->toitAvant) - 4, $this->t('plan.vantaux_'.$c->vantaux, ['largeur' => self::mm(2 * $libre / $c->vantaux)]));
        $f->texte($droite + .8, $v->y($c->toitAvant) - 9.4, $this->t('plan.ouverture'), 2.6);
        $v->repere($hr, 1200, $droite, $v->y(1200), $this->t('plan.debord'));

        $valeurs = [
            'largeur' => self::mm($this->largeur), 'profondeur' => self::mm($this->profondeur), 'surface' => self::nombre($this->largeur * $this->profondeur / 1e6),
            'avant' => self::nombre(floor($c->sousFace(self::M) / 10) / 100, 2), 'arriere' => self::nombre(floor($c->sabliereArriere / 10 + .5) / 100, 2),
            'passage' => self::mm(2 * $libre), 'hauteur' => self::mm($this->p->n('porte_hauteur')), 'vantail' => self::mm(2 * $libre / $c->vantaux - 100),
            'plots' => $c->appuis(), 'dessous' => self::mm($c->dessousPoutre), 'rangs' => \count($c->plotsY), 'ipe' => $c->poutre, 'pente' => self::nombre($this->p->n('pente')),
            'rampe' => self::mm($c->rampe), 'plancher' => self::mm($this->ffl), 'brute' => self::mm($c->porteBrute), 'maximum' => self::mm($this->profondeur - 150), 'emprise' => self::nombre($c->emprise()),
        ];
        $projet = $this->points('plan.projet', 5, $valeurs);
        $projet[1] = $this->t('plan.projet.ouvrant_'.$c->vantaux, $valeurs);
        if (null !== $c->cuve) {
            $projet[2] = $this->t('plan.projet.cuve', $valeurs);
        }
        $y = $f->notes(290, 278, 114, $this->t('plan.projet.titre'), $projet, 2.8);
        $y = $this->note($f, 290, $y - 4, 114, 'plan.gabarits', 4, 2.8, $valeurs);
        $avant = [...$this->points('plan.avant', 2), $this->t($c->emprise() > 20 ? 'plan.avant.permis' : 'plan.avant.declaration', $valeurs)];
        $y = $f->notes(290, $y - 4, 114, $this->t('plan.avant.titre'), $avant, 2.8);
        if ($this->p->renforce()) {
            $y = $this->note($f, 290, $y - 4, 114, 'plan.renforcee', 2 === $c->vantaux ? 5 : 4, 2.8);
        }
        foreach ($c->alertes() as $alerte) {
            $parametres = $alerte['parametres'];
            if (isset($parametres['engin'])) {
                $parametres['engin'] = $this->t('engins.'.$parametres['engin']);
            }
            $y = $f->paragraphe(290, $y - 2, $this->t('alertes.'.$alerte['cle'], $parametres), 114, 2.8, true, Feuille::ROUGE);
        }

        return $f;
    }

    public function fondations(): Feuille
    {
        $c = $this->c;
        $f = $this->feuille('plots');
        [$hx, $ext] = [$c->demiOssature, $c->exterieurP];
        $demi = $c->plot / 2;
        [$gauche, $fond] = [$c->plotsX[0] - $demi, $c->plotsY[\count($c->plotsY) - 1] + $demi];
        $etendue = [min($gauche, -$hx), min(45 - $demi, 0), max(-$gauche, $hx), max($fond, $ext)];
        $a = VuePlan::dans($f, [29, 125, 169, 265.5], $etendue, 25);
        $b = VuePlan::dans($f, [173, 125, 313, 265.5], $etendue, 25);
        $this->titre($f, 20, 281, 'plots.implantation', $a);
        $this->titre($f, 179, 281, 'plots.plancher', $b);
        $a->poly([[-$hx, 0], [$hx, 0], [$hx, $ext], [-$hx, $ext]], null, .2, Feuille::GRIS, self::TIRETS);
        foreach ($c->plotsX as $x) {
            foreach ($c->plotsY as $y) {
                $a->rect($x - $demi, $y - $demi, $x + $demi, $y + $demi, self::BETON);
                $a->rect($x - 60, $y - 60, $x + 60, $y + 60, Feuille::GRIS, .2);
            }
        }
        [$x1, $y1, $y2] = [$c->plotsX[0], $c->plotsY[0], $c->plotsY[\count($c->plotsY) - 1]];
        $a->ligne($x1, $y1, -$x1, $y2, .2, Feuille::ROUGE, [3, 1]);
        $a->ligne(-$x1, $y1, $x1, $y2, .2, Feuille::ROUGE, [3, 1]);
        $angle = rad2deg(atan2($y2 - $y1, -2 * $x1));
        $a->texte($x1 * .5 - 40, $y1 + ($y2 - $y1) * .25 + 40, $this->t('plots.diagonale', ['valeur' => $c->diagonalePlots()]), 2.6, false, 'centre', Feuille::ROUGE, $angle);
        $a->coteH($c->plotsX, $a->y($fond) + 5, $fond);
        $a->coteH([$x1, -$x1], $a->y($fond) + 10, $fond, [$this->t('cote.axes', ['valeur' => self::mm(-2 * $x1)])]);
        $a->coteV($c->plotsY, $a->x($gauche) - 4.5, $gauche);
        $a->coteV([$y1, $y2], $a->x($gauche) - 9, $gauche);
        foreach ([$a, $b] as $vue) {
            $f->texte($vue->x(0), $vue->y($etendue[1]) - 5, $this->t('avant_porte'), 3, true, 'centre');
        }

        $reperes = [];
        foreach ($c->plotsY as $y) {
            $b->rect(-$hx, $y - 45, $hx, $y + 45, self::BOIS_COUPE);
            $b->ligne(-$hx, $y, $hx, $y, .12);
            array_push($reperes, $y - 45, $y + 45);
        }
        for ($i = 0; $i < \count($c->plotsY) - 1; ++$i) {
            foreach ($this->axesSolives() as $x) {
                $b->rect($x - 22.5, $c->plotsY[$i] + 45, $x + 22.5, $c->plotsY[$i + 1] - 45, self::BOIS, .2);
            }
        }
        foreach ($c->plotsX as $x) {
            foreach ($c->plotsY as $y) {
                $b->poly([[$x - $demi, $y - $demi], [$x + $demi, $y - $demi], [$x + $demi, $y + $demi], [$x - $demi, $y + $demi]], null, .15, Feuille::GRIS, [1, 1]);
            }
        }
        $b->coteH([-$hx, ...\array_slice($c->solives, 1, -1), $hx], $b->y($fond) + 5, $ext, [], 2.4);
        $b->coteH([-$hx, $hx], $b->y($fond) + 10, $ext);
        $b->coteV($reperes, $b->x(max(-$gauche, $hx)) + 6, $hx);
        $b->coteV([0, $ext], $b->x(max(-$gauche, $hx)) + 11.5, $hx);
        $valeurs = [
            'poutre' => $c->poutre, 'rangs' => \count($c->plotsY), 'longueur' => self::mm($c->exterieurL), 'profondeur' => self::mm($ext), 'solive' => $c->longueurSolive(),
            'solives' => (\count($c->plotsY) - 1) * (\count($c->solives) + 2), 'axes_x' => self::mm(-2 * $x1), 'axes_y' => self::mm($y2 - $y1), 'diagonale' => $c->diagonalePlots(),
        ];
        $y = $this->note($f, 332, 281, 76, 'plots.notes', 6, 2.7, $valeurs);
        $this->note($f, 332, $y - 4, 76, 'plots.pose', 3, 2.7, $valeurs);
        $this->detailPlot($f);
        $this->detailRampe($f);

        return $f;
    }

    public function facades(): Feuille
    {
        $c = $this->c;
        $f = $this->feuille('facades');
        [$hx, $hb, $hr, $ffl] = [$c->demiOssature, $c->demiBardage, $c->demiToit, $this->ffl];
        $maximum = $c->hauteurMaximale();
        $face = [-$hr - 150, 0, $hr + 150, $maximum];
        $longueur = [min($c->toitAvant - 200, -$this->peau - $c->rampe - 195), 0, $c->toitArriere + 205, $maximum];
        $echelle = max(VuePlan::dans($f, [25, 172, 160, 274], $face, 30)->echelle, VuePlan::dans($f, [190, 172, 403, 274], $longueur, 30)->echelle);
        $bas = $ffl - 60;
        $sous = $c->dessousPoutre;
        $rive = $ffl + $c->sousFace($c->toitAvant);
        $faite = $ffl + $c->dessusToit($c->toitAvant) + $c->releve;
        $brute = $c->porteBrute / 2;
        $libre = $this->p->n('porte_largeur') / 2;
        $hporte = $this->p->n('porte_hauteur');

        $v = VuePlan::dans($f, [25, 172, 160, 274], $face, $echelle);
        $this->titre($f, 20, 282, 'facades.avant', $v);
        $this->plots($v, $c->plotsX);
        $this->bandeSousPlancher($v, $sous, $bas);
        $v->rect(-$brute, 0, $brute, $ffl, self::CLAIR);
        $v->rect(-$hb, $bas, $hb, $rive + 20, self::BARDAGE);
        self::lames($v, -$hb, $hb, $bas, static fn (float $x): float => $rive);
        self::plantes($v, -$hr + 60, $hr - 60, static fn (float $x): float => $faite - 10);
        $v->rect(-$hr - 22, $rive, $hr + 22, $faite, self::BOIS_COUPE, .35);
        $v->rect(-$brute, $ffl, $brute, $ffl + $c->porteHauteurBrute, self::BOIS_COUPE);
        $v->rect(-$brute, 0, $brute, $ffl, self::CLAIR);
        $largeurVantail = 2 * $libre / $c->vantaux;
        foreach (2 === $c->vantaux ? [-1, 1] : [1] as $s) {
            $pivot = $s * $libre;
            $v->rect($pivot, $ffl + 10, $pivot - $s * ($largeurVantail - 4), $ffl + $hporte, self::PORTE, .35);
            for ($i = 1; $i < 7; ++$i) {
                $x = $pivot - $s * $largeurVantail * $i / 7;
                $v->ligne($x, $ffl + 10, $x, $ffl + $hporte, .1, Feuille::GRIS);
            }
            foreach ([250, $hporte / 2, $hporte - 250] as $z) {
                $v->rect($pivot, $ffl + $z - 25, $pivot - $s * 600 * min(1, $largeurVantail / 1000), $ffl + $z + 25, self::NOIR, .1);
            }
        }
        $poignee = 2 === $c->vantaux ? 40 : -$libre + 60;
        $v->rect($poignee, $ffl + 1000, $poignee + 30, $ffl + 1200, self::NOIR, .1);
        $v->texte(0, $ffl * .4, $this->t('rampe'), 2.8);
        $v->sol($face[0], $face[2]);
        $v->coteV([0, $ffl, $ffl + $hporte, $rive, $faite], $v->x(-$hr) - 7, -$hr, [self::mm($ffl), $this->t('cote.libre', ['valeur' => self::mm($hporte)]), self::mm($rive - $ffl - $hporte), self::mm($faite - $rive)]);
        $v->coteV([0, $faite], $v->x(-$hr) - 12.5, -$hr, [$this->t('cote.maximum', ['valeur' => $maximum])]);
        $v->coteH([-$hb, -$libre, $libre, $hb], $v->y(0) - 7, 0, [self::mm($hb - $libre), $this->t('cote.passage', ['valeur' => self::mm(2 * $libre)]), self::mm($hb - $libre)]);
        $v->coteH([-$hr - 22, $hr + 22], $v->y(0) - 12.5, 0, [$this->t('cote.hors_bandeaux', ['valeur' => self::mm(2 * $hr + 44)])]);

        $v = VuePlan::dans($f, [25, 45, 160, 147], $face, $echelle);
        $this->titre($f, 20, 152, 'facades.arriere', $v);
        $this->plots($v, $c->plotsX);
        $this->bandeSousPlancher($v, $sous, $bas);
        $rb = $ffl + $c->sousFace($c->toitArriere);
        $rt = $ffl + $c->dessusToit($c->toitArriere) + $this->tapis();
        $v->rect(-$hb, $bas, $hb, $rb + 20, self::BARDAGE);
        self::lames($v, -$hb, $hb, $bas, static fn (float $x): float => $rb);
        $v->rect(-$hr, $rt, $hr, $faite - $c->releve + 80, self::VEGETAL, .2);
        self::plantes($v, -$hr + 60, $hr - 60, fn (float $x): float => $faite - $c->releve + 60);
        foreach ([-1, 1] as $s) {
            $v->poly([[$s * $hr, $rb], [$s * ($hr + 22), $rb], [$s * ($hr + 22), $faite], [$s * $hr, $faite]], self::BOIS_COUPE, .2);
        }
        $v->rect(-$hr, $rb, $hr, $rt, self::BOIS_COUPE, .35);
        $v->rect(-$hr, $rb + 95, $hr, $rb + 215, self::ZINC, .3);
        $v->rect($hb + 10, 60, $hb + 90, $rb + 95, self::ZINC);
        $grille = $this->largeur * .3;
        foreach ([-$grille, $grille] as $x) {
            $v->rect($x - 150, $bas + 100, $x + 150, $bas + 200, self::BLANC);
            foreach ([1, 2, 3] as $k) {
                $v->ligne($x - 150, $bas + 100 + $k * 25, $x + 150, $bas + 100 + $k * 25, .1);
            }
        }
        $v->sol($face[0], $face[2]);
        $v->coteV([0, $rb, $rt], $v->x(-$hr) - 7, -$hr);
        $v->coteH([-$hb, $hb], $v->y(0) - 7, 0, [$this->t('cote.hors_bardage', ['valeur' => self::mm(2 * $hb)])]);
        $x = $v->x($hr) + 4;
        $v->repere($grille, $bas + 150, $x, 42.5, $this->t('facades.grille'));
        $v->repere($hb + 50, $rb * .4, $x, $v->y($rb * .4), $this->t('facades.descente'));
        $v->repere($hr - 200, $rb + 160, $x, $v->y($rb + 160), $this->t('facades.gouttiere'));

        $this->faceLaterale($f, 1, [190, 172, 403, 274], $longueur, $echelle, 'facades.droite', 282);
        $this->faceLaterale($f, -1, [190, 45, 403, 147], $longueur, $echelle, 'facades.gauche', 152);

        return $f;
    }

    public function coupe(): Feuille
    {
        $c = $this->c;
        $f = $this->feuille('coupe');
        [$ffl, $ext, $sous] = [$this->ffl, $c->exterieurP, $c->dessousPoutre];
        $k = $c->cuve;
        $fond = null === $k ? $this->p->n('fondation') : 200 - $k->fond;
        $maximum = $c->hauteurMaximale();
        [$gauche, $droite] = [min($c->toitAvant - 300, -$this->peau - $c->rampe - 145, null === $k ? 0 : $k->fouilleY1 - 300), max($c->toitArriere + 205, null === $k ? 0 : $k->fouilleY2 + 300)];
        $v = VuePlan::dans($f, [18, 30, 333, 240], [$gauche, -$fond, $droite, $maximum], 20);
        $this->titre($f, 20, 281, 'coupe.titre', $v);
        $z = static fn (float $hauteur): float => $ffl + $hauteur;
        $v->rect($gauche + 50, -$fond, $droite, 0, '#efe6d6', 0);
        if (null !== $k) {
            $this->cuveCoupe($v, $gauche, $droite);
        } else {
            $this->plotsCoupe($v, $gauche, $droite);
        }
        $v->rect(0, $ffl - CalculAbri::PANNEAU_SOL, $ext, $ffl, self::PANNEAU);
        if (null !== $k) {
            $v->rect($k->trappeY1 + 4, $ffl - CalculAbri::PANNEAU_SOL, $k->trappeY2 - 4, $ffl, self::TRAPPE, .3, Feuille::ROUGE);
        }
        $this->rampe($v);
        $this->seuil($v);

        // Mur latéral vu de l'intérieur.
        [$avant, $arriere] = [self::M, self::M + $this->profondeur];
        $v->poly([[$avant, $z(0)], [$arriere, $z(0)], [$arriere, $z($c->sousFace($arriere))], [$avant, $z($c->sousFace($avant))]], '#fbf6ea', .15);
        $v->rect($avant, $z(0), $arriere, $z(45), self::BOIS, .12);
        foreach ($c->montantsCote as $s) {
            [$g, $d] = [$avant + $s - 22.5, $avant + $s + 22.5];
            $v->poly([[$g, $z(45)], [$d, $z(45)], [$d, $z($c->sousFace($d) - 45)], [$g, $z($c->sousFace($g) - 45)]], self::BOIS, .12);
        }
        $v->poly([[$avant, $z($c->sousFace($avant) - 45)], [$arriere, $z($c->sousFace($arriere) - 45)], [$arriere, $z($c->sousFace($arriere))], [$avant, $z($c->sousFace($avant))]], self::BOIS, .12);

        // Mur arrière puis mur avant, coupés.
        $zar = $c->sabliereArriere;
        $v->rect($arriere, $z(0), $ext, $z(45), self::BOIS_COUPE);
        $v->rect($arriere, $z(45), $ext, $z($zar - 90), self::BOIS);
        $v->rect($arriere, $z($zar - 90), $ext, $z($zar - 45), self::BOIS_COUPE);
        $v->rect($arriere, $z($zar - 45), $ext, $z($zar), self::BOIS_COUPE);
        $v->rect($ext, $z(-60), $ext + 12, $z($c->sousFace($ext) + $c->chevronVertical()), self::PANNEAU, .12);
        $v->rect($ext + 34, $z(-60), $ext + $this->peau, $z($c->sousFace($ext)), self::BARDAGE, .2);
        [$hbrut, $linteau, $hporte] = [$c->porteHauteurBrute, $c->linteau, $this->p->n('porte_hauteur')];
        $v->rect(0, $z($hbrut), self::M, $z($hbrut + $linteau), self::BOIS_COUPE);
        $v->rect(0, $z($hbrut + $linteau), self::M, $z($hbrut + $linteau + 45), self::BOIS_COUPE);
        $v->rect(0, $z($hbrut + $linteau + 45), self::M, $z($c->sabliereAvant), self::BOIS_COUPE);
        $v->rect(-$this->peau, $z($hporte + 5), self::M, $z($hbrut), self::BOIS);
        $v->rect(-12, $z($hbrut), 0, $z($c->sousFace(0) + $c->chevronVertical()), self::PANNEAU, .12);
        $v->rect(-$this->peau, $z($hbrut), -34, $z($c->sousFace(-$this->peau)), self::BARDAGE, .2);
        $v->rect(-$this->peau, $z(10), -34, $z($hporte), self::BARDAGE);
        $v->rect(-34, $z(10), 11, $z($hporte), self::BOIS);

        // Toiture.
        [$ya, $yr] = [$c->toitAvant, $c->toitArriere];
        $bande = static fn (float $o1, float $o2, float $a, float $b): array => [[$a, $z($c->sousFace($a) + $o1)], [$b, $z($c->sousFace($b) + $o1)], [$b, $z($c->sousFace($b) + $o2)], [$a, $z($c->sousFace($a) + $o2)]];
        $t = $c->chevronVertical() + CalculAbri::OSB_TOIT;
        $s = $this->p->n('substrat');
        $v->poly($bande(0, $c->chevronVertical(), $ya, $yr), self::BOIS, .35);
        $v->poly($bande($c->chevronVertical(), $t, $ya, $yr), self::PANNEAU, .2);
        $v->poly($bande($t, $t + 27, $ya, $yr), '#c9d3d6', .12);
        $v->poly($bande($t + 27, $t + 40 + $s, $ya, $ya + 100), self::GRAVIER, .12);
        $v->poly($bande($t + 27, $t + 27 + $s, $ya + 100, $yr - 200), self::SUBSTRAT, .12);
        $v->poly($bande($t + 27, $t + 40 + $s, $yr - 200, $yr), self::GRAVIER, .12);
        $v->poly($bande($t + 27 + $s, $t + 50 + $s, $ya + 100, $yr - 200), self::VEGETAL, .12);
        self::plantes($v, $ya + 130, $yr - 240, fn (float $x): float => $z($c->sousFace($x) + $t + 45 + $s));
        $v->rect($ya - 22, $z($c->sousFace($ya)), $ya, $z($c->dessusToit($ya) + $c->releve), self::BOIS_COUPE, .3);
        $v->rect($yr, $z($c->sousFace($yr)), $yr + 22, $z($c->dessusToit($yr)), self::BOIS_COUPE, .3);
        $v->rect($yr + 22, $z($c->sousFace($yr) + 95), $yr + 142, $z($c->sousFace($yr) + 205), self::ZINC, .3);

        $v->coteV([$z(0), $z($hporte)], $v->x(330), null, [$this->t('cote.passage', ['valeur' => self::mm($hporte)])], 3);
        $v->coteV([$z(0), $z($c->sousFace($arriere))], $v->x($arriere) - 3, null, [$this->t('cote.sous_chevron', ['valeur' => $zar])], 3);
        $v->coteH([$avant, $arriere], $v->y($z(700)), null, [$this->t('cote.interieur', ['valeur' => self::mm($this->profondeur)])], 3.4);
        $v->coteV([...(null === $k ? [-$fond] : [$k->fond, $k->base, -$k->couverture]), 0, $sous, $ffl, $z($zar), $z($c->dessusToit($yr))], $v->x($droite) + 5, $yr + 35);
        $v->coteV([0, $ffl, $z($c->sabliereAvant), $maximum], $v->x($ya) - 8, null);
        $f->ligne($v->x($ya) - 9.5, $v->y($maximum), $v->x($ya) - 1, $v->y($maximum), .1, Feuille::GRIS);
        $v->coteV([0, $maximum], $v->x($ya) - 14, null, [$this->t('cote.maximum', ['valeur' => $maximum])]);
        $haut = $v->y($maximum);
        $f->repere($v->x(700), $v->y($z($c->sousFace(700) + 100)), $v->x(700), $haut + 15, $this->t('coupe.chevrons', ['section' => $c->chevron, 'entraxe' => self::mm($c->chevrons[2] - $c->chevrons[1])]));
        $f->repere($v->x(1900), $v->y($z($c->sousFace(1900) + $t + 60)), $v->x(1900), $haut + 8, $this->t('coupe.complexe'));
        $f->texte($v->x($avant), $haut + 30, $this->t('coupe.pente', ['pente' => self::nombre($this->p->n('pente')), 'denivele' => self::mm($c->sabliereAvant - $zar)]), 3.2, true);
        $v->repere(47, $z($hbrut + 100), $v->x(47), $haut + 22, $this->t('coupe.linteau', ['section' => $linteau]));
        $v->repere(-45, $z(550), $v->x($ya) - 18, $v->y($z(550)), $this->t('coupe.porte'), true);
        $v->texte(-$this->peau - $c->rampe * .55, $ffl * 1.35, $this->t('rampe_pente_minuscule', ['pente' => self::nombre($this->p->n('rampe_pente'))]), 3);
        $paroi = $this->points('coupe.paroi', 5, ['bas' => self::mm($ffl - 60), 'osb' => $c->osbMurs]);
        if ($this->p->renforce()) {
            $paroi[1] = $this->t('coupe.paroi.renforce');
        }
        $y = $f->notes(345, 281, 63, $this->t('coupe.paroi.titre'), $paroi, 2.7);
        $y = $this->note($f, 345, $y - 4, 63, 'coupe.aeration', 4);
        $this->note($f, 345, $y - 4, 63, 'coupe.contreventement', 3, 2.7, ['trumeau' => self::mm($c->trumeau)]);

        return $f;
    }

    /** Poutres sous le plancher vues de face : bois sur plots, acier sur cuve. */
    private function bandeSousPlancher(VuePlan $v, float $sous, float $bas): void
    {
        $demi = null === $this->c->cuve ? $this->c->demiOssature : $this->c->cuve->longueurIpe / 2;
        $v->rect(-$demi, $sous, $demi, $bas, null === $this->c->cuve ? self::BOIS_COUPE : self::ACIER, .2);
    }

    /** Coupe A-A sous le plancher : plots, poutres doubles et solives. */
    private function plotsCoupe(VuePlan $v, float $gauche, float $droite): void
    {
        $c = $this->c;
        [$demi, $fond, $sous, $ext] = [$c->plot / 2, $this->p->n('fondation'), $c->dessousPoutre, $c->exterieurP];
        $v->rect(-100, -100, $ext + 110, 0, self::GRAVIER, .1);
        foreach ($c->plotsY as $y) {
            $v->rect($y - $demi, -$fond, $y + $demi, 50, self::BETON);
            $v->rect($y - 10, 50, $y + 10, $sous, Feuille::GRIS, .1);
            $v->rect($y - 60, 50, $y + 60, 58, Feuille::GRIS, .1);
            $v->rect($y - 60, $sous - 8, $y + 60, $sous, Feuille::GRIS, .1);
            $v->rect($y - 45, $sous, $y, $sous + $c->poutre, self::BOIS_COUPE);
            $v->rect($y, $sous, $y + 45, $sous + $c->poutre, self::BOIS_COUPE);
        }
        for ($i = 0; $i < \count($c->plotsY) - 1; ++$i) {
            $v->rect($c->plotsY[$i] + 45, $sous, $c->plotsY[$i + 1] - 45, $sous + $c->poutre, self::BOIS);
        }
        $v->sol($gauche, 45 - $demi);
        $v->sol($c->plotsY[\count($c->plotsY) - 1] + $demi, $droite);
    }

    /** Coupe A-A sous le plancher : cuve et fouille dans l'axe, poutres acier coupées, pieux en arrière-plan. */
    private function cuveCoupe(VuePlan $v, float $gauche, float $droite): void
    {
        $c = $this->c;
        $k = $c->cuve ?? throw new \LogicException('cuve');
        $this->cuveCoupee($v, $k->y1, $k->y2, $k->regardY, FondationsCuve::MARGE_FOUILLE);
        $haut = $this->ffl - CalculAbri::PANNEAU_SOL;
        foreach ($c->plotsY as $y) {
            $v->poly([[$y - FondationsCuve::PIEU_RAYON, $k->fond - 200], [$y + FondationsCuve::PIEU_RAYON, $k->fond - 200], [$y + FondationsCuve::PIEU_RAYON, $k->dessousAcier - 12], [$y - FondationsCuve::PIEU_RAYON, $k->dessousAcier - 12]], null, .2, Feuille::GRIS, self::TIRETS);
            $this->ipe($v, $y);
        }
        for ($i = 0; $i < \count($c->plotsY) - 1; ++$i) {
            $debut = $i === $k->travee ? $k->trappeY2 + 90 : $c->plotsY[$i] + $k->aile / 2;
            $v->rect($debut, $haut - FondationsCuve::SOLIVE, $c->plotsY[$i + 1] - $k->aile / 2, $haut, self::BOIS);
        }
        $v->rect($k->trappeY2, $haut - FondationsCuve::SOLIVE, $k->trappeY2 + 45, $haut, self::BOIS_COUPE);
        $v->rect($k->trappeY2 + 45, $haut - FondationsCuve::SOLIVE, $k->trappeY2 + 90, $haut, self::BOIS_COUPE);
        $v->sol($gauche, $k->regardY - $k->regardRayon - 20);
        $v->sol($k->regardY + $k->regardRayon + 20, $droite);
    }

    /** Épaisseur du complexe végétal au-dessus de l'OSB. */
    private function tapis(): float
    {
        return $this->p->n('substrat') + 50;
    }

    private function vantail(VuePlan $v, float $pivot, float $largeur, int $s): void
    {
        $arc = [];
        for ($degres = 0; $degres <= 90; $degres += 3) {
            $arc[] = [$pivot - $s * $largeur * cos(deg2rad($degres)), -$this->peau - $largeur * sin(deg2rad($degres))];
        }
        $v->poly($arc, null, .15, Feuille::ROUGE, [1.5, 1], false);
        $v->rect($pivot, -$this->peau - $largeur, $pivot + $s * 45, -$this->peau, self::BARDAGE);
    }

    private function engins(VuePlan $v, float $porte): void
    {
        $engins = $this->p->engins();
        $total = array_sum(array_column($engins, 'largeur'));
        $place = $total + 100 <= $porte ? $porte : max($this->largeur, $total + 100);
        $ecart = ($place - $total) / (\count($engins) + 1);
        $x = -$place / 2 + $ecart;
        foreach ($engins as $e) {
            $axe = $x + $e['largeur'] / 2;
            $x += $e['largeur'] + $ecart;
            $y = self::M + max(60, min(220, ($this->profondeur - $e['longueur']) / 2));
            match ($e['type']) {
                'velomobile' => $this->velomobile($v, $axe, $y, $e['longueur'], $e['largeur']),
                'triporteur' => $this->triporteur($v, $axe, $y, $e['longueur'], $e['largeur']),
                default => $this->deuxRoues($v, $axe, $y, $e['longueur'], $e['largeur'], 'biporteur' === $e['type']),
            };
            $milieu = $v->y($y + $e['longueur'] * ('velomobile' === $e['type'] ? .34 : .28));
            $taille = min(2.6, 2.6 * $e['largeur'] / $v->echelle / 26);
            foreach ([$this->t('engins.'.$e['type']) => 0, self::mm($e['longueur']).' × '.self::mm($e['largeur']) => 1] as $texte => $rang) {
                $largeur = Police::largeur((string) $texte, $taille, 0 === $rang) + 1.4;
                $v->feuille->rectangle($v->x($axe) - $largeur / 2, $milieu - .8 - $rang * 3.6, $v->x($axe) + $largeur / 2, $milieu + 2.6 - $rang * 3.6, 'velomobile' === $e['type'] ? '#cfe0e8' : self::BLANC, 0);
                $v->feuille->texte($v->x($axe), $milieu - $rang * 3.6, (string) $texte, $taille, 0 === $rang, 'centre');
            }
        }
    }

    private function velomobile(VuePlan $v, float $axe, float $y, float $longueur, float $largeur): void
    {
        $bord = [];
        foreach ([[0, 0], [.03, .5], [.12, .82], [.28, 1], [.45, .98], [.62, .78], [.8, .42], [.93, .16], [1, 0]] as [$t, $w]) {
            $bord[] = [$axe + $w * $largeur / 2, $y + $longueur * (1 - $t)];
        }
        $miroir = array_map(static fn (array $p): array => [2 * $axe - $p[0], $p[1]], array_reverse($bord));
        $v->poly([...$bord, ...$miroir], '#cfe0e8', .3);
        $v->cercle($axe, $y + $longueur * .55, $largeur * .22, self::BLANC, .2);
        foreach ([-1, 1] as $s) {
            $v->rect($axe + $s * $largeur * .375 - 25, $y + $longueur * .64, $axe + $s * $largeur * .375 + 25, $y + $longueur * .82, self::NOIR, .1);
        }
        $v->rect($axe - 20, $y + $longueur * .05, $axe + 20, $y + $longueur * .17, self::NOIR, .1);
    }

    private function triporteur(VuePlan $v, float $axe, float $y, float $longueur, float $largeur): void
    {
        $k = $longueur / 2200;
        $l = $largeur / 900;
        $v->rect($axe - 20, $y, $axe + 20, $y + 650 * $k, self::NOIR, .1);
        $v->ligne($axe, $y + 600 * $k, $axe, $y + 1350 * $k, .8);
        $v->poly([[$axe - 110, $y + 460 * $k], [$axe + 110, $y + 460 * $k], [$axe + 30, $y + 740 * $k], [$axe - 30, $y + 740 * $k]], Feuille::GRIS, .2);
        $v->rect($axe - 320 * $l, $y + 1300 * $k, $axe + 320 * $l, $y + 2150 * $k, '#d8e6cf', .3);
        $v->ligne($axe - 330 * $l, $y + 1180 * $k, $axe + 330 * $l, $y + 1180 * $k, .7);
        foreach ([-1, 1] as $s) {
            $v->rect($axe + $s * 425 * $l - 25, $y + 1450 * $k, $axe + $s * 425 * $l + 25, $y + 1950 * $k, self::NOIR, .1);
        }
    }

    private function deuxRoues(VuePlan $v, float $axe, float $y, float $longueur, float $largeur, bool $caisse): void
    {
        $v->rect($axe - 20, $y, $axe + 20, $y + $longueur * ($caisse ? .24 : .37), self::NOIR, .1);
        $v->rect($axe - 20, $y + $longueur * ($caisse ? .81 : .63), $axe + 20, $y + $longueur, self::NOIR, .1);
        $v->ligne($axe, $y + $longueur * .2, $axe, $y + $longueur * .82, .8);
        $v->poly([[$axe - 80, $y + $longueur * .2], [$axe + 80, $y + $longueur * .2], [$axe + 25, $y + $longueur * .32], [$axe - 25, $y + $longueur * .32]], Feuille::GRIS, .2);
        $guidon = $y + $longueur * ($caisse ? .45 : .62);
        $v->ligne($axe - $largeur / 2, $guidon, $axe + $largeur / 2, $guidon, .7);
        if ($caisse) {
            $v->rect($axe - $largeur * .45, $y + $longueur * .49, $axe + $largeur * .45, $y + $longueur * .79, '#d8e6cf', .3);
        }
    }

    private function detailPlot(Feuille $f): void
    {
        $c = $this->c;
        [$demi, $fond, $ffl, $sous] = [$c->plot / 2, $this->p->n('fondation'), $this->ffl, $c->dessousPoutre];
        $bord = $demi + 180;
        $d = VuePlan::dans($f, [24, 25, 104, 111.5], [-$bord, -$fond, $bord, $ffl], 10);
        $this->titre($f, 20, 115, 'plots.detail_plot', $d);
        $d->rect(-$bord, -$fond, $bord, 0, '#e6dac6', 0);
        $d->rect(-$demi, -$fond, $demi, 50, self::BETON, .35);
        foreach ([-1, 1] as $s) {
            $d->rect($s * $demi, -100, $s * $bord, 0, self::GRAVIER, .15);
        }
        $d->sol(-$bord, -$demi);
        $d->sol($demi, $bord);
        foreach ([-$demi + 80, 0, $demi - 80] as $x) {
            $d->ligne($x, -$fond + 60, $x, 10, .35, Feuille::GRIS);
        }
        $d->rect(-60, 50, 60, 58, Feuille::GRIS);
        $d->rect(-10, 58, 10, $sous - 8, Feuille::GRIS);
        $d->rect(-60, $sous - 8, 60, $sous, Feuille::GRIS);
        foreach ([-1, 1] as $s) {
            $d->rect($s * 45, $sous, $s * 50, $sous + 86, Feuille::GRIS, .15);
        }
        $d->rect(-45, $sous, 0, $sous + $c->poutre, self::BOIS_COUPE);
        $d->rect(0, $sous, 45, $sous + $c->poutre, self::BOIS_COUPE);
        $d->rect(-45, $ffl - CalculAbri::PANNEAU_SOL, $bord - 50, $ffl, self::PANNEAU);
        $d->coteV([-$fond, 0, 50, $sous, $sous + $c->poutre, $ffl], $d->x(-$bord) - 4, -$demi);
        $d->coteH([-$demi, $demi], $d->y(-$fond) + 2.5, null, [$c->plot.' × '.$c->plot]);
        $valeurs = ['poutre' => $c->poutre, 'dessous' => self::mm($sous), 'plancher' => self::mm($ffl), 'fondation' => self::mm($fond)];
        foreach ([[150, $ffl - 10], [30, $sous + 66], [8, $sous - 39], [$demi - 50, 40], [$bord - 80, -50], [$demi - 80, -$fond * .45], [0, -$fond * .86]] as $i => [$x, $z]) {
            $d->repere($x, $z, 112, [109.5, 102.5, 95.5, 88.5, 81.5, 58, 40][$i], $this->t('plots.plot.'.($i + 1), $valeurs));
        }
        $f->paragraphe(112, 73, $this->t('plots.plot.regle'), 56, 2.8, true, Feuille::ROUGE);
        $f->paragraphe(112, 34, $this->t('plots.plot.gel', $valeurs), 56, 2.6);
    }

    /** @param \Closure(float): float $haut */
    private static function lames(VuePlan $v, float $x1, float $x2, float $bas, \Closure $haut): void
    {
        [$h1, $h2] = [$haut($x1), $haut($x2)];
        for ($z = $bas + 135; $z < max($h1, $h2); $z += 135) {
            if ($h1 >= $z && $h2 >= $z) {
                $v->ligne($x1, $z, $x2, $z, .1, Feuille::GRIS);
                continue;
            }
            $x = $x1 + ($z - $h1) / ($h2 - $h1) * ($x2 - $x1);
            $h1 > $z ? $v->ligne($x1, $z, $x, $z, .1, Feuille::GRIS) : $v->ligne($x, $z, $x2, $z, .1, Feuille::GRIS);
        }
    }

    /**
     * @param array{0: float, 1: float, 2: float, 3: float} $cadre
     * @param array{0: float, 1: float, 2: float, 3: float} $etendue
     */
    private function faceLaterale(Feuille $f, int $m, array $cadre, array $etendue, int $echelle, string $titre, float $yTitre): void
    {
        $c = $this->c;
        $v = VuePlan::dans($f, $cadre, $m > 0 ? $etendue : [-$etendue[2], $etendue[1], -$etendue[0], $etendue[3]], $echelle);
        $this->titre($f, 200, $yTitre, $titre, $v);
        [$ffl, $ext, $peau, $bas] = [$this->ffl, $c->exterieurP, $this->peau, $this->ffl - 60];
        [$ya, $yr] = [$c->toitAvant, $c->toitArriere];
        $z = fn (float $y): float => $ffl + $c->sousFace($y);
        $toit = $c->chevronVertical() + CalculAbri::OSB_TOIT + $c->releve;
        $this->plots($v, array_map(static fn (float $y): float => $m * $y, $c->plotsY));
        $v->rect(0, $c->dessousPoutre, $m * $ext, $bas, self::BOIS_COUPE, .2);
        $v->poly([[-$m * $peau, $bas], [$m * ($ext + $peau), $bas], [$m * ($ext + $peau), $z($ext + $peau) + 20], [-$m * $peau, $z(-$peau) + 20]], self::BARDAGE);
        self::lames($v, min(-$m * $peau, $m * ($ext + $peau)), max(-$m * $peau, $m * ($ext + $peau)), $bas, static fn (float $x): float => $z($x * $m));
        self::plantes($v, min($m * $ya, $m * $yr) + 60, max($m * $ya, $m * $yr) - 60, static fn (float $x): float => $z($x * $m) + $toit - 10);
        $v->poly([[$m * ($ya - 22), $z($ya)], [$m * ($yr + 22), $z($yr)], [$m * ($yr + 22), $z($yr) + $toit], [$m * ($ya - 22), $z($ya) + $toit]], self::BOIS_COUPE, .35);
        $v->rect($m * ($yr + 22), $z($yr) + 95, $m * ($yr + 142), $z($yr) + 215, self::ZINC);
        $v->poly([[$m * (-$peau - $c->rampe), 0], [-$m * $peau, 0], [-$m * $peau, $ffl]], self::CLAIR);
        $v->rect($m * (-$peau - 22), $ffl + 10, -$m * $peau, $ffl + $this->p->n('porte_hauteur'), self::PORTE, .2);
        $v->sol(min($m * $etendue[0], $m * $etendue[2]), max($m * $etendue[0], $m * $etendue[2]));
        $libelles = [$this->t('cote.rampe_apres', ['valeur' => self::mm($c->rampe)]), $this->t('cote.hors_bardage', ['valeur' => self::mm($ext + 2 * $peau)])];
        $v->coteH([$m * (-$peau - $c->rampe), -$m * $peau, $m * ($ext + $peau)], $v->y(0) - 7, 0, $m > 0 ? $libelles : array_reverse($libelles));
        $v->coteH([$m * ($ya - 22), $m * ($yr + 22)], $v->y(0) - 12.5, 0, [$this->t('cote.hors_bandeaux', ['valeur' => self::mm($yr - $ya + 44)])]);
        $v->coteV([0, $z($yr) + $toit], $v->x($m * $yr) + $m * 8, $m * $yr);
        $milieu = $ext / 2;
        $y = $v->y($z($milieu) + $toit) + 6;
        $v->feuille->texte($v->x($m * $milieu), $y, $this->t('pente', ['pente' => self::nombre($this->p->n('pente'))]), 2.8, true, 'centre');
        self::fleche($v->feuille, $v->x($m * $milieu) + $m * 13, $y + 1, $m);
    }

    /** Sens d'écoulement de l'eau. */
    private static function fleche(Feuille $f, float $x, float $y, int $m): void
    {
        $f->ligne($x, $y, $x + $m * 7, $y, .4);
        $f->polygone([[$x + $m * 7, $y - 1], [$x + $m * 7, $y + 1], [$x + $m * 9, $y]], Feuille::ENCRE, .1);
    }
}
