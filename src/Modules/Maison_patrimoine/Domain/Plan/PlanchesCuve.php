<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/** Planches propres à l'abri sur cuve : pieux et plancher, cuve et fouille, situation par rapport à la maison. */
final class PlanchesCuve extends OutilsAbri
{
    private const MUR = '#c9b8a6';

    private const MAISON = '#f0ebe4';

    private const BETON_MAISON = '#cfd3d4';

    /** Épaisseur du mur de la maison et profondeur de pièce dessinée derrière. */
    private const MUR_MAISON = 300;

    private const PIECE = 650;

    private function k(): FondationsCuve
    {
        return $this->c->cuve ?? throw new \LogicException('cuve');
    }

    public function pieux(): Feuille
    {
        $c = $this->c;
        $k = $this->k();
        $f = $this->feuille('pieux');
        [$hx, $ext, $xp] = [$c->demiOssature, $c->exterieurP, $k->pieuX];
        $demiIpe = $k->longueurIpe / 2;
        $etendue = [-$demiIpe - 120, min($k->y1, 0) - 120, $demiIpe + 120, max($k->y2, $ext) + 120];
        $a = VuePlan::dans($f, [29, 125, 169, 265.5], $etendue, 25);
        $b = VuePlan::dans($f, [173, 125, 313, 265.5], $etendue, 25);
        $this->titre($f, 20, 281, 'pieux.implantation', $a);
        $this->titre($f, 179, 281, 'pieux.plancher', $b);

        // A. Pieux, cuve et diagonales.
        $a->poly([[-$hx, 0], [$hx, 0], [$hx, $ext], [-$hx, $ext]], null, .2, Feuille::GRIS, self::TIRETS);
        $this->cuveDessus($a, false);
        $milieu = ($k->y1 + $k->y2) / 2 + ($k->regardY < ($k->y1 + $k->y2) / 2 ? 350 : -350);
        $a->texte(0, $milieu, $this->t('pieux.cuve'), 2.8, true);
        $a->texte(0, $milieu - 150, self::mm($k->longueur).' × '.self::mm($k->largeur), 2.6);
        $a->texte(0, $k->regardY - 30, $this->t('pieux.regard'), 2.4);
        [$y1, $y2] = [$c->plotsY[0], $c->plotsY[\count($c->plotsY) - 1]];
        $a->ligne(-$xp, $y1, $xp, $y2, .2, Feuille::ROUGE, [3, 1]);
        $a->ligne($xp, $y1, -$xp, $y2, .2, Feuille::ROUGE, [3, 1]);
        $angle = rad2deg(atan2($y2 - $y1, 2 * $xp));
        $a->texte(-$xp * .55, $y1 + ($y2 - $y1) * .225 + 60, $this->t('plots.diagonale', ['valeur' => $c->diagonalePlots()]), 2.6, false, 'centre', Feuille::ROUGE, $angle);
        foreach ($c->plotsY as $y) {
            $a->poly([[-$demiIpe, $y - $k->aile / 2], [$demiIpe, $y - $k->aile / 2], [$demiIpe, $y + $k->aile / 2], [-$demiIpe, $y + $k->aile / 2]], null, .15, Feuille::GRIS, [1, 1]);
            foreach ([-$xp, $xp] as $x) {
                $a->cercle($x, $y, 100, self::BETON, .2);
                $a->cercle($x, $y, FondationsCuve::PIEU_RAYON, self::CUVE, .2);
            }
        }
        $haut = $etendue[3];
        $a->coteH([-$xp, -$k->largeur / 2, $k->largeur / 2, $xp], $a->y($haut) + 4, $haut);
        $a->coteH([-$xp, $xp], $a->y($haut) + 9, $haut, [$this->t('cote.axes', ['valeur' => self::mm(2 * $xp)])]);
        $a->coteV($c->plotsY, $a->x(-$demiIpe) - 4, -$demiIpe);
        foreach ([$a, $b] as $vue) {
            $f->texte($vue->x(0), $vue->y($etendue[1]) - 5, $this->t('avant_porte'), 3, true, 'centre');
        }

        // B. Poutres, solives et trappe.
        $b->cercle(0, $k->regardY, $k->regardRayon, self::EAU, .2);
        foreach ($c->plotsY as $y) {
            $b->rect(-$demiIpe, $y - $k->aile / 2, $demiIpe, $y + $k->aile / 2, self::ACIER, .25);
            $b->ligne(-$demiIpe, $y, $demiIpe, $y, .12);
        }
        $doubles = [$k->solivesTrappe + 45, -$k->solivesTrappe - 45];
        for ($i = 0; $i < \count($c->plotsY) - 1; ++$i) {
            $debut = $c->plotsY[$i] + $k->aile / 2;
            $fin = $c->plotsY[$i + 1] - $k->aile / 2;
            $axes = $i === $k->travee ? [...$this->axesSolives(), ...$doubles] : $this->axesSolives();
            foreach ($axes as $x) {
                $coupee = $i === $k->travee && \in_array($x, $k->coupees, true);
                $b->rect($x - 22.5, $coupee ? $k->trappeY2 + 90 : $debut, $x + 22.5, $fin, self::BOIS, .2);
            }
        }
        $b->rect(-$k->trappeX, $k->trappeY2, $k->trappeX, $k->trappeY2 + 45, self::BOIS_COUPE, .2);
        $b->rect(-$k->trappeX, $k->trappeY2 + 45, $k->trappeX, $k->trappeY2 + 90, self::BOIS_COUPE, .2);
        $b->rect(-$k->trappeX, $k->trappeY1, $k->trappeX, $k->trappeY2, null, .5, Feuille::ROUGE);
        $b->texte(0, ($k->trappeY1 + $k->trappeY2) / 2 + 60, $this->t('pieux.trappe'), 2.8, true, 'centre', Feuille::ROUGE);
        $b->texte(0, ($k->trappeY1 + $k->trappeY2) / 2 - 80, self::mm(2 * $k->trappeX).' × '.self::mm($k->trappeY2 - $k->trappeY1), 2.6);
        if ($this->p->renforce()) {
            foreach ([-1, 1] as $s) {
                $b->rect($s * $k->ancrageX - 80, $k->ancrageY - 80, $s * $k->ancrageX + 80, $k->ancrageY + 80, self::CUVE, .25);
                $b->cercle($s * $k->ancrageX, $k->ancrageY, 25, self::BLANC, .15);
            }
            $b->repere(-$k->ancrageX, $k->ancrageY + 85, 172, $b->y($k->ancrageY + 85), $this->t('pieux.ancrage'));
        }
        $b->coteH([-$hx, ...\array_slice($c->solives, 1, -1), $hx], $b->y($haut) + 4, $ext, [], 2.4);
        $b->coteH([-$demiIpe, $demiIpe], $b->y($haut) + 9, $ext, [$this->t('pieux.longueur_ipe', ['valeur' => self::mm($k->longueurIpe)])]);
        $reperes = [0.0, $ext];
        foreach ($c->plotsY as $y) {
            array_push($reperes, $y - $k->aile / 2, $y + $k->aile / 2);
        }
        array_push($reperes, $k->trappeY2, $k->trappeY2 + 90);
        $b->coteV(array_values(array_unique(array_map(static fn (float $y): float => round($y), $reperes))), $b->x($demiIpe) + 5, $demiIpe, [], 2.2);

        $valeurs = [
            'pieux' => $c->appuis(), 'distance' => self::mm($k->distancePieux()), 'charge' => self::nombre($k->chargePieu), 'ipe' => $k->ipe, 'rangs' => \count($c->plotsY),
            'longueur' => self::mm($k->longueurIpe), 'solive' => $c->longueurSolive(), 'coupees' => \count($k->coupees), 'chevetre' => self::mm(2 * $k->trappeX),
            'plancher' => self::mm($c->exterieurL).' × '.self::mm($ext), 'axes_x' => self::mm(2 * $xp), 'axes_y' => self::mm($y2 - $y1), 'diagonale' => $c->diagonalePlots(),
            'vide' => self::mm($k->dessousAcier),
        ];
        $y = $this->note($f, 328, 281, 80, 'pieux.notes', 5, 2.6, $valeurs);
        if ($this->p->renforce()) {
            $y = $this->note($f, 328, $y - 3, 80, 'pieux.ancrages', 1, 2.6);
        }
        $y = $this->note($f, 328, $y - 3, 80, 'pieux.plancher_notes', 3, 2.6, $valeurs);
        $this->note($f, 328, $y - 3, 80, 'pieux.pose', 2, 2.6, $valeurs);
        $this->detailPieu($f);
        $this->detailRampe($f);

        return $f;
    }

    public function cuve(): Feuille
    {
        $c = $this->c;
        $k = $this->k();
        $f = $this->feuille('cuve');
        [$xp, $hx, $hb, $ffl] = [$k->pieuX, $c->demiOssature, $c->demiBardage, $this->ffl];
        $w = $k->largeur / 2;
        $r = $k->regardRayon;
        $pied = $k->fond - 1500;

        // A. Coupe en travers au droit du regard.
        $bord = max($k->fouilleX, $xp, $hb) + 250;
        $v = VuePlan::dans($f, [20, 24, 186, 274], [-$bord, $pied - 60, $bord, $ffl + 1200], 25);
        $this->titre($f, 20, 281, 'cuve.travers', $v);
        $v->rect(-$bord, $pied - 60, $bord, 0, self::TERRE, 0);
        $this->cuveCoupee($v, -$w, $w, 0, FondationsCuve::MARGE_FOUILLE);
        foreach ([-1, 1] as $s) {
            $v->rect($s * $k->fouilleX, $k->fond, $s * ($k->fouilleX + 60), 120, self::BOIS_COUPE, .15);
            $v->rect($s * $xp - FondationsCuve::PIEU_RAYON, $pied, $s * $xp + FondationsCuve::PIEU_RAYON, $k->dessousAcier - 12, self::ACIER, .3);
            $v->rect($s * $xp - 100, $k->dessousAcier - 12, $s * $xp + 100, $k->dessousAcier, self::CUVE, .1);
        }
        $v->sol(-$bord, -$k->fouilleX - 60);
        $v->sol(-$k->fouilleX, -$r - 20);
        $v->sol($r + 20, $k->fouilleX);
        $v->sol($k->fouilleX + 60, $bord);
        $v->rect(-$k->longueurIpe / 2, $k->dessousAcier, $k->longueurIpe / 2, $k->dessousAcier + $k->ipe, '#c5ced2', .25);
        foreach ($this->axesSolives() as $x) {
            if (!\in_array($x, $k->coupees, true)) {
                $v->rect($x - 22.5, $ffl - CalculAbri::PANNEAU_SOL - FondationsCuve::SOLIVE, $x + 22.5, $ffl - CalculAbri::PANNEAU_SOL, self::BOIS_COUPE, .15);
            }
        }
        $v->rect(-$hx, $ffl - CalculAbri::PANNEAU_SOL, -$k->trappeX, $ffl, self::PANNEAU);
        $v->rect($k->trappeX, $ffl - CalculAbri::PANNEAU_SOL, $hx, $ffl, self::PANNEAU);
        $v->rect(-$k->trappeX + 3, $ffl - CalculAbri::PANNEAU_SOL, $k->trappeX - 3, $ffl, self::TRAPPE, .3, Feuille::ROUGE);
        foreach ([-1, 1] as $s) {
            $v->rect($s * ($hx - CalculAbri::MONTANT), $ffl, $s * $hx, $ffl + 1200, self::BOIS, .2);
            $v->rect($s * ($hx + $c->osbMurs + 22), $ffl - 60, $s * $hb, $ffl + 1200, self::BARDAGE, .15);
        }
        $v->texte(0, $k->base + $k->hauteur * .45, $this->t('cuve.volume'), 3.6, true);
        $v->texte(0, $ffl + 520, $this->t('cuve.interieur'), 2.8);
        $v->coteH([-$xp, -$w, $w, $xp], $v->y($ffl + 1200) + 5);
        $v->coteH([-$xp, $xp], $v->y($ffl + 1200) + 10, null, [$this->t('cuve.entre_pieux', ['valeur' => self::mm(2 * $xp)])]);
        $v->coteH([-$k->fouilleX, $k->fouilleX], $v->y($k->fond) - 7, $k->fond, [$this->t('cuve.fond_fouille', ['valeur' => self::mm(2 * $k->fouilleX)])]);
        $v->coteV([$pied, $k->fond, $k->base, $k->base + $k->hauteur, 0, $ffl], $v->x(-$bord) - 4, null, [$this->t('cuve.enfoncement'), (string) FondationsCuve::LIT, self::mm($k->hauteur), self::mm($k->couverture), self::mm($ffl)]);
        $x = 191;
        $v->repere($k->trappeX - 40, $ffl - 10, $x, $v->y($ffl) + 6, $this->t('cuve.reperes.trappe'));
        $v->repere($xp + 150, $k->dessousAcier + $k->ipe / 2, $x, $v->y($ffl) - 2, $this->t('cuve.reperes.ipe', ['ipe' => $k->ipe]));
        $v->repere($r - 20, -$k->couverture / 2, $x, $v->y(-$k->couverture / 2), $this->t('cuve.reperes.rehausse'));
        $v->repere($w + 200, $k->base + $k->hauteur * .6, $x, $v->y($k->base + $k->hauteur * .6), $this->t('cuve.reperes.remblai'));
        $v->repere($k->fouilleX + 30, $k->base + $k->hauteur * .2, $x, $v->y($k->base + $k->hauteur * .2), $this->t('cuve.reperes.blindage'));
        $v->repere(400, $k->fond + 70, $x, $v->y($k->fond + 70) - 6, $this->t('cuve.reperes.lit', ['lit' => FondationsCuve::LIT]));
        $v->repere($xp, $pied + 500, $x, $v->y($pied + 500), $this->t('cuve.reperes.pieu'));

        // B. Fouille et tuyaux, vue de dessus.
        $k2 = $c->parametres->sensMaison();
        $large = max($k->fouilleX, $xp + 80, $hb) + 300;
        $p = VuePlan::dans($f, [228, 150, 322, 274], [-$large, $k->fouilleY1 - 250, $large, $k->fouilleY2 + 900], 40);
        $this->titre($f, 228, 281, 'cuve.dessus', $p);
        $p->rect(-$k->fouilleX, $k->fouilleY1, $k->fouilleX, $k->fouilleY2, '#ece8df', .4, Feuille::ROUGE);
        $p->poly([[-$hb, -$this->peau], [$hb, -$this->peau], [$hb, $c->exterieurP + $this->peau], [-$hb, $c->exterieurP + $this->peau]], null, .2, Feuille::GRIS, self::TIRETS);
        $this->cuveDessus($p);
        $p->ligne($k2 * $r, $k->regardY, $k2 * $large, $k->regardY, 1, self::ARRIVEE);
        $p->ligne(0, $k->y2, 0, $k->fouilleY2 + 800, 1, self::TROP_PLEIN);
        $p->texte($k2 * ($large - 250), $k->regardY + 60, $this->t('cuve.arrivee'), 2.4, false, 'centre', self::ARRIVEE);
        $p->texte(80, $k->fouilleY2 + 550, $this->t('cuve.trop_plein'), 2.4, false, 'gauche', self::TROP_PLEIN);
        $p->texte(0, $k->regardY - 30, $this->t('pieux.regard'), 2.2);
        $f->texte($p->x(0), $p->y($k->fouilleY1) - 14, $this->t('avant'), 2.4, true, 'centre');
        $p->coteV([$k->fouilleY1, $k->y1, $k->y2, $k->fouilleY2], $p->x($large) - 2, $k->fouilleX, [(string) FondationsCuve::MARGE_FOUILLE, self::mm($k->longueur), (string) FondationsCuve::MARGE_FOUILLE]);
        $p->coteH([-$k->fouilleX, -$w, $w, $k->fouilleX], $p->y($k->fouilleY1) - 4, $k->fouilleY1);
        $p->coteH([-$k->fouilleX, $k->fouilleX], $p->y($k->fouilleY1) - 9);

        // C. Trappe et regard, coupe dans l'axe.
        [$debut, $fin] = [$c->plotsY[$k->travee] - 120, $k->trappeY2 + 320];
        $t = VuePlan::dans($f, [228, 30, 322, 128], [$debut, -260, $fin, $ffl + 40], 10);
        $this->titre($f, 228, 133, 'cuve.trappe', $t);
        $t->rect($debut, -230, $fin, 0, self::GRAVIER, 0);
        $t->rect($k->regardY - $r, -230, $k->regardY + $r, FondationsCuve::COUVERCLE - 40, self::BLANC, .5, self::CUVE);
        $t->rect($k->regardY - $r - 20, FondationsCuve::COUVERCLE - 40, $k->regardY + $r + 20, FondationsCuve::COUVERCLE, self::CUVE, .2);
        $t->ligne($debut, 0, $k->regardY - $r - 20, 0, .5);
        $t->ligne($k->regardY + $r + 20, 0, $fin, 0, .5);
        $this->ipe($t, $c->plotsY[$k->travee]);
        $haut = $ffl - CalculAbri::PANNEAU_SOL;
        $t->rect($k->trappeY2, $haut - FondationsCuve::SOLIVE, $k->trappeY2 + 45, $haut, self::BOIS_COUPE);
        $t->rect($k->trappeY2 + 45, $haut - FondationsCuve::SOLIVE, $k->trappeY2 + 90, $haut, self::BOIS_COUPE);
        $t->rect($k->trappeY2 + 90, $haut - FondationsCuve::SOLIVE, $fin, $haut, self::BOIS);
        $t->rect($k->trappeY2, $haut, $fin, $ffl, self::PANNEAU);
        $t->rect($debut, $haut, $k->trappeY1, $ffl, self::PANNEAU);
        $t->rect($k->trappeY1 + 4, $haut, $k->trappeY2 - 4, $ffl, self::TRAPPE, .35, Feuille::ROUGE);
        $pas = ($k->trappeY2 - $k->trappeY1 - 45) / 3;
        for ($i = 0; $i < 4; ++$i) {
            $y = $k->trappeY1 + 15 + $i * $pas;
            $t->rect($y, $haut - 95, min($y + 45, $k->trappeY2 - 15), $haut, self::BOIS_COUPE, .15);
        }
        $t->coteH([$k->trappeY1, $k->trappeY2], $t->y($ffl) + 5, $ffl, [$this->t('cuve.clair', ['valeur' => self::mm($k->trappeY2 - $k->trappeY1)])]);
        $t->coteV([FondationsCuve::COUVERCLE, $haut - 95], $t->x($fin) + 3, $fin, [], 2.3);
        $t->repere($k->regardY + $r * .3, -120, $t->x($fin) + 2, $t->y(-230) - 5, $this->t('cuve.reperes.couvercle', ['diametre' => self::mm(2 * $r), 'dessus' => FondationsCuve::COUVERCLE]), true);
        $t->repere(($k->trappeY1 + $k->trappeY2) / 2, $ffl - 10, $t->x($fin) - 8, $t->y($ffl) + 10, $this->t('cuve.reperes.panneau'), true);

        $valeurs = [
            'longueur' => self::mm($k->longueur), 'largeur' => self::mm($k->largeur), 'hauteur' => self::mm($k->hauteur), 'base' => self::mm(-$k->base),
            'couverture' => self::mm($k->couverture), 'volume' => self::nombre(ceil($k->volumeFouille())), 'distance' => (string) FondationsCuve::DISTANCE_CUVE,
        ];
        $y = $this->note($f, 330, 281, 77, 'cuve.fouille', 5, 2.55, $valeurs);
        $y = $this->note($f, 330, $y - 2, 77, 'cuve.raccordements', 4, 2.55, $valeurs);
        $y = $this->note($f, 330, $y - 2, 77, 'cuve.notes_trappe', 4, 2.55, $valeurs);
        $f->paragraphe(330, $y - 1, $this->t('cuve.accord', $valeurs), 77, 2.7, true, Feuille::ROUGE);

        return $f;
    }

    public function situation(): Feuille
    {
        $c = $this->c;
        $k = $this->k();
        $f = $this->feuille('situation');
        $s = $this->p->sensMaison();
        $distance = $this->p->n('maison_distance');
        [$hb, $hr, $xp] = [$c->demiBardage, $c->demiToit, $k->pieuX];
        $facade = $hb + $distance;
        $r = $k->regardRayon;
        $tuyau = $facade - $r;
        $arrivee = $k->arrivee();
        $depart = $arrivee + $tuyau * .01;
        $filtre = ($facade + $k->fouilleX) / 2;
        // Abscisses comptées vers la maison : $s * $x dans la vue.
        $vers = static fn (float $x): float => $s * $x;
        $rect = static function (VuePlan $v, float $x1, float $y1, float $x2, float $y2, ?string $fond, float $trait = .25, string $couleur = Feuille::ENCRE) use ($vers): void {
            $v->rect(min($vers($x1), $vers($x2)), $y1, max($vers($x1), $vers($x2)), $y2, $fond, $trait, $couleur);
        };

        // A. Vue de dessus.
        [$bas, $haut] = [-$this->peau - $c->rampe - 700, max($c->toitArriere, $k->fouilleY2) + 2600];
        $gauche = min($vers(-$hr - 400), $vers($facade + self::MUR_MAISON + self::PIECE));
        $droite = max($vers(-$hr - 400), $vers($facade + self::MUR_MAISON + self::PIECE));
        $v = VuePlan::dans($f, [20, 26, 196, 270], [$gauche, $bas, $droite, $haut], 50);
        $this->titre($f, 20, 281, 'situation.dessus', $v);
        $rect($v, $facade, $bas + 200, $facade + self::MUR_MAISON, $haut - 200, self::MUR, .4);
        $rect($v, $facade + self::MUR_MAISON, $bas + 200, $facade + self::MUR_MAISON + self::PIECE, $haut - 200, self::MAISON, 0);
        $v->texte($vers($facade + self::MUR_MAISON + self::PIECE / 2), ($bas + $haut) / 2, $this->t('situation.maison'), 4, true, 'centre', Feuille::ENCRE, 90);
        $v->poly([[-$hr, $c->toitAvant], [$hr, $c->toitAvant], [$hr, $c->toitArriere], [-$hr, $c->toitArriere]], null, .2, self::FEUILLAGE, [3, 1.5]);
        $v->rect(-$c->porteBrute / 2, -$this->peau - $c->rampe, $c->porteBrute / 2, -$this->peau, self::CLAIR, .2);
        $v->rect(-$hb, -$this->peau, $hb, $c->exterieurP + $this->peau, self::PANNEAU, .5);
        $v->poly([[-$k->fouilleX, $k->fouilleY1], [$k->fouilleX, $k->fouilleY1], [$k->fouilleX, $k->fouilleY2], [-$k->fouilleX, $k->fouilleY2]], null, .35, Feuille::ROUGE, [2, 1]);
        $this->cuveDessus($v);
        $v->ligne($vers($facade), $k->regardY, $vers($r), $k->regardY, 1.1, self::ARRIVEE);
        $v->ligne(0, $k->y2, 0, $haut - 500, 1.1, self::TROP_PLEIN);
        $v->feuille->polygone([[$v->x(0) - 1.3, $v->y($haut - 500)], [$v->x(0) + 1.3, $v->y($haut - 500)], [$v->x(0), $v->y($haut - 500) + 2.6]], self::TROP_PLEIN, .1, self::TROP_PLEIN);
        $rect($v, $filtre - 200, $k->regardY - 200, $filtre + 200, $k->regardY + 200, self::BLANC, .35);
        $v->texte($vers($filtre), $k->regardY - 60, 'F', 3, true);
        $v->texte(0, ($k->y1 + $k->y2) / 2 + 300, $this->t('pieux.cuve'), 3, true);
        $v->texte(0, -$this->peau - $c->rampe / 2, $this->t('rampe'), 2.8);
        $f->texte($v->x(0), $v->y($bas) - 3, $this->t('avant_porte'), 2.8, true, 'centre');
        $v->texte($vers(($facade + $filtre) / 2), $k->regardY + 120, $this->t('situation.arrivee'), 2.6, false, 'centre', self::ARRIVEE);
        // Côté maison : il y a toujours la place entre l'abri et la façade.
        $calage = $s > 0 ? 'gauche' : 'droite';
        $v->texte($s * 160, $haut - 1100, $this->t('situation.trop_plein'), 2.8, false, $calage, self::TROP_PLEIN);
        $v->coteH([$vers($facade), $vers($hb)], $v->y($c->exterieurP / 2), null, [self::mm($distance)], 3.2);
        $v->coteH([$vers($facade), $vers($k->fouilleX)], $v->y($k->fouilleY2) + 6, null, [$this->t('situation.jusqua_fouille', ['valeur' => self::mm($facade - $k->fouilleX)])], 2.8);
        $v->coteH([$vers($facade), $vers($r)], $v->y($k->regardY) - 10, null, [$this->t('situation.longueur_tuyau', ['valeur' => self::mm($tuyau)])], 2.8);

        // B. Coupe en travers au droit du regard.
        $toit = $this->ffl + $c->sousFace($k->regardY);
        $sommet = $toit + $c->chevronVertical() + CalculAbri::OSB_TOIT + $c->releve;
        $g2 = min($vers(-$hr - 300), $vers($facade + self::MUR_MAISON + self::PIECE));
        $d2 = max($vers(-$hr - 300), $vers($facade + self::MUR_MAISON + self::PIECE));
        $fond = min($k->fond, -1100) - 400;
        $w = VuePlan::dans($f, [200, 162, 408, 272], [$g2, $fond, $d2, max(2700, $sommet) + 100], 50);
        $this->titre($f, 200, 281, 'situation.coupe', $w);
        $w->rect($g2, $fond, $d2, 0, self::TERRE, 0);
        $rect($w, $facade, -900, $facade + self::MUR_MAISON, 2700, self::MUR, .4);
        $rect($w, $facade - 100, -1100, $facade + self::MUR_MAISON + 100, -800, self::BETON_MAISON, .3);
        $rect($w, $facade + self::MUR_MAISON, 0, $facade + self::MUR_MAISON + self::PIECE, 2700, self::MAISON, 0);
        $this->cuveCoupee($w, -$k->largeur / 2, $k->largeur / 2, 0, FondationsCuve::MARGE_FOUILLE);
        foreach ([-$xp, $xp] as $x) {
            $w->rect($x - FondationsCuve::PIEU_RAYON, $fond, $x + FondationsCuve::PIEU_RAYON, $k->dessousAcier - 12, self::ACIER, .2);
        }
        $w->rect(-$k->longueurIpe / 2, $k->dessousAcier, $k->longueurIpe / 2, $k->dessousAcier + $k->ipe, self::ACIER, .2);
        $w->rect(-$c->demiOssature, $this->ffl - CalculAbri::PANNEAU_SOL, $c->demiOssature, $this->ffl, self::PANNEAU, .15);
        $w->rect(-$hb, $this->ffl - 60, $hb, $toit, self::BARDAGE, .3);
        $w->rect(-$hr, $toit, $hr, $sommet, self::BOIS_COUPE, .3);
        $w->texte(0, ($this->ffl + $toit) / 2, $this->t('situation.abri'), 3.2, true);
        $w->sol($g2, $d2);
        $w->ligne($vers($facade - 60), 2700, $vers($facade - 60), $depart, 1, self::ZINC);
        $w->ligne($vers($facade - 60), $depart, $vers($r), $arrivee, 1.1, self::ARRIVEE);
        $rect($w, $facade, $depart - 55, $facade + self::MUR_MAISON, $depart + 55, self::BLANC, .2);
        $rect($w, $filtre - 200, -700, $filtre + 200, 0, self::BLANC, .4);
        $w->texte($vers($filtre), -450, 'F', 3, true);
        $w->coteH([$vers($facade), $vers($hb)], $w->y(900), null, [self::mm($distance)], 3.2);
        $w->coteH([$vers($facade), $vers($k->fouilleX)], $w->y($k->fond) - 3, null, [self::mm($facade - $k->fouilleX)], 2.8);
        $w->coteV([$k->fond, 0], $w->x(-$s * ($hr + 300)) - $s * 4, null, [$this->t('situation.fouille', ['valeur' => self::mm(-$k->fond)])]);

        $valeurs = [
            'longueur' => self::nombre($tuyau / 1000, 2), 'depart' => self::mm(-$depart), 'arrivee' => self::mm(-$arrivee), 'trop_plein' => self::mm(-$k->tropPlein()),
            'fouille' => self::mm($facade - $k->fouilleX), 'profondeur' => self::mm(-$k->fond), 'distance' => self::mm($distance), 'cuve' => self::mm($k->longueur),
            'cote' => $this->t('situation.cote_'.$this->p->choix('maison_cote')),
        ];
        $this->note($f, 200, 150, 98, 'situation.tuyaux', 4, 2.7, $valeurs);
        $y = $this->note($f, 305, 150, 100, 'situation.controles', 5, 2.7, $valeurs);
        $f->paragraphe(200, min(56, $y - 3), $this->t('situation.avertissement', $valeurs), 205, 2.8, true, Feuille::ROUGE);

        return $f;
    }

    /** Tête de pieu, platine, poutre acier et plancher. */
    private function detailPieu(Feuille $f): void
    {
        $k = $this->k();
        [$ffl, $sous] = [$this->ffl, $k->dessousAcier];
        $haut = $ffl - CalculAbri::PANNEAU_SOL;
        $fourrure = $sous + ($k->ipe - FondationsCuve::SOLIVE) / 2;
        $d = VuePlan::dans($f, [24, 25, 104, 111.5], [-380, -560, 380, $ffl], 10);
        $this->titre($f, 20, 115, 'pieux.detail', $d);
        $d->rect(-380, -560, 380, 0, self::TERRE, 0);
        $d->rect(-380, -100, 380, 0, self::GRAVIER, .15);
        $d->rect(-FondationsCuve::PIEU_RAYON, -560, FondationsCuve::PIEU_RAYON, $sous - 12, self::ACIER, .35);
        $d->sol(-380, -FondationsCuve::PIEU_RAYON);
        $d->sol(FondationsCuve::PIEU_RAYON, 380);
        $d->rect(-100, $sous - 12, 100, $sous, self::CUVE, .15);
        $this->ipe($d, 0);
        foreach ([-1, 1] as $s) {
            $d->rect(min($s * 2.65, $s * 44.5), $fourrure, max($s * 2.65, $s * 44.5), $fourrure + FondationsCuve::SOLIVE, self::BOIS_COUPE, .2);
        }
        $d->rect(48, $haut - FondationsCuve::SOLIVE, 330, $haut, self::BOIS);
        $d->rect(-45, $haut, 330, $ffl, self::PANNEAU);
        $d->coteV([-560, 0, $sous, $sous + $k->ipe, $ffl], $d->x(-380) - 4, -FondationsCuve::PIEU_RAYON, ['', $this->t('pieux.vide', ['valeur' => self::mm($sous)]), (string) $k->ipe, self::mm($ffl - $sous - $k->ipe)]);
        $valeurs = ['plancher' => self::mm($ffl), 'ipe' => $k->ipe, 'dessous' => self::mm($sous)];
        foreach ([[200, $ffl - 10], [200, $haut - 80], [24, $fourrure + 70], [2, $sous + $k->ipe - 12], [85, $sous - 6], [300, -50], [20, -420]] as $i => [$x, $z]) {
            $d->repere($x, $z, 112, [109.5, 102.5, 95.5, 88.5, 81.5, 74.5, 54][$i], $this->t('pieux.tete.'.($i + 1), $valeurs));
        }
        $f->paragraphe(112, 66, $this->t('pieux.tete.regle'), 56, 2.8, true, Feuille::ROUGE);
        $f->paragraphe(112, 46, $this->t('pieux.tete.profondeur'), 56, 2.6);
    }
}
