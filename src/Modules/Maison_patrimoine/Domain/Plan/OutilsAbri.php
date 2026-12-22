<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/** Couleurs, textes et éléments communs aux planches de l'abri. */
abstract class OutilsAbri
{
    protected const BOIS = '#ecd2a4';
    protected const BOIS_COUPE = '#d9b57a';
    protected const PORTE = '#dcb67c';
    protected const BETON = '#cfd3d4';
    protected const VEGETAL = '#9dbf7a';
    protected const FEUILLAGE = '#5f8a3f';
    protected const SUBSTRAT = '#b99c78';
    protected const PANNEAU = '#f5e8cd';
    protected const CLAIR = '#f3f5f5';
    protected const NOIR = '#333333';
    protected const BARDAGE = '#e3c08d';
    protected const ZINC = '#aab4b8';
    protected const GRAVIER = '#dfe2e3';
    protected const BLANC = '#ffffff';
    protected const EAU = '#bcd9ea';
    protected const CUVE = '#4a565b';
    protected const ACIER = '#8d9aa1';
    protected const TERRE = '#e6dac6';
    protected const REMBLAI = '#c7ccce';
    protected const TRAPPE = '#e8a48f';
    protected const ARRIVEE = '#2f7fa8';
    protected const TROP_PLEIN = '#8a5a2b';
    protected const TIRETS = [2, 1];

    protected readonly ParametresAbri $p;

    /** Hauteur du plancher fini au-dessus du sol. */
    protected readonly float $ffl;

    protected readonly float $largeur;

    protected readonly float $profondeur;

    /** OSB, lame d'air et bardage des murs. */
    protected readonly float $peau;

    /** @param \Closure(string, array<string, scalar>=): string $texte traduit une clé de `maison_patrimoine.abri` */
    public function __construct(protected readonly CalculAbri $c, private readonly \Closure $texte)
    {
        $this->p = $c->parametres;
        $this->ffl = $this->p->n('plancher');
        $this->largeur = $this->p->n('largeur');
        $this->profondeur = $this->p->n('profondeur');
        $this->peau = $c->peau;
    }

    /** @param array<string, scalar> $parametres */
    protected function t(string $cle, array $parametres = []): string
    {
        return ($this->texte)($cle, $parametres);
    }

    /**
     * Points numérotés d'une note : `<cle>.1`, `<cle>.2`….
     *
     * @param array<string, scalar> $parametres
     *
     * @return list<string>
     */
    protected function points(string $cle, int $nombre, array $parametres = []): array
    {
        return array_map(fn (int $i): string => $this->t($cle.'.'.$i, $parametres), range(1, $nombre));
    }

    protected static function mm(float $valeur): string
    {
        return (string) (int) round($valeur);
    }

    protected static function nombre(float $valeur, int $decimales = 1): string
    {
        return ParametresAbri::ecrire($valeur, $decimales);
    }

    protected function feuille(string $cle): Feuille
    {
        $numero = PlanchesAbri::numero($this->c, $cle);
        $titre = $this->t('planches.'.$cle);
        $f = new Feuille($titre);
        $f->rectangle(7, 7, 413, 290, null, .5);
        $f->ligne(7, 19, 413, 19, .35);
        $f->texte(11, 11.3, $this->t('titre', ['largeur' => self::nombre($this->largeur / 1000, 2), 'profondeur' => self::nombre($this->profondeur / 1000, 2)]), 4.2, true);
        $f->texte(92, 11.3, $titre, 4.2);
        $f->texte(300, 11.3, $this->t('cotes'), 3.2);
        $f->texte(409, 11.3, $this->t('planche', ['numero' => $numero, 'total' => \count(PlanchesAbri::titres($this->c))]), 3.6, true, 'droite');

        return $f;
    }

    /** Titre d'une vue, suivi de son échelle. */
    protected function titre(Feuille $f, float $x, float $y, string $cle, ?VuePlan $vue = null): void
    {
        $f->texte($x, $y, $this->t($cle).(null === $vue ? '' : ' (1:'.$vue->echelle.')'), 3.8, true);
    }

    /** @param array<string, scalar> $parametres */
    protected function note(Feuille $f, float $x, float $y, float $largeur, string $cle, int $points, float $corps = 2.7, array $parametres = []): float
    {
        return $f->notes($x, $y, $largeur, $this->t($cle.'.titre'), $this->points($cle, $points, $parametres), $corps);
    }

    /** Valeur irrégulière mais toujours la même pour un rang : deux tracés du même plan sont identiques. */
    protected static function tirage(int $rang, float $min, float $max): float
    {
        return $min + ($max - $min) * (crc32('b'.$rang) % 1000) / 1000;
    }

    /** @param \Closure(float): float $hauteur */
    protected static function plantes(VuePlan $v, float $x1, float $x2, \Closure $hauteur, float $pas = 28, float $min = 30, float $max = 80): void
    {
        for ($x = $x1, $i = 0; $x < $x2; $x += $pas, $i += 2) {
            $z = $hauteur($x);
            $v->ligne($x, $z, $x + self::tirage($i, -$pas * .9, $pas * .9), $z + self::tirage($i + 1, $min, $max), .25, self::FEUILLAGE);
        }
    }

    /** @param list<float> $axes plots, ou pieux sur une cuve, vus en élévation */
    protected function plots(VuePlan $v, array $axes): void
    {
        $sous = $this->c->dessousPoutre;
        $demi = $this->c->plot / 2;
        if (null !== $this->c->cuve) {
            foreach ($axes as $x) {
                $v->rect($x - $demi, 0, $x + $demi, $sous - 12, self::ACIER, .15);
                $v->rect($x - 100, $sous - 12, $x + 100, $sous, self::CUVE, .1);
            }

            return;
        }
        foreach ($axes as $x) {
            $v->rect($x - $demi, 0, $x + $demi, 50, self::BETON);
            $v->rect($x - 15, 50, $x + 15, $sous, Feuille::GRIS, .15);
            $v->rect($x - 60, $sous - 8, $x + 60, $sous, Feuille::GRIS, .15);
        }
    }

    /** Rampe en coupe : platelage, lambourdes, longrine, dallette ; y négatif vers l'extérieur. */
    protected function rampe(VuePlan $v): void
    {
        [$bas, $haut] = [-$this->peau - $this->c->rampe, -$this->peau];
        $pente = $this->ffl / $this->c->rampe;
        $appui = $this->appuiRampe();
        $v->rect($bas - 60, -200, $bas + 240, 0, self::BETON);
        $v->rect($appui - 150, -60, $appui + 150, 0, self::BETON);
        $v->poly([[$bas + 28 / $pente, 0], [$haut, $this->ffl - 28], [$haut, $this->ffl - 173], [$haut - ($this->ffl - 173) / $pente, 0]], self::BOIS);
        $v->poly([[$bas, 0], [$bas + 28 / $pente, 0], [$haut, $this->ffl - 28], [$haut, $this->ffl]], self::BOIS_COUPE);
    }

    /** Milieu de la dallette qui porte le pied des lambourdes. */
    protected function appuiRampe(): float
    {
        return $this->c->appuiRampe();
    }

    /** Cale de seuil et bavette, au nu du bardage. */
    protected function seuil(VuePlan $v): void
    {
        $v->rect(-$this->peau, $this->c->dessousPoutre, 0, $this->ffl - 3, self::BOIS_COUPE, .2);
        $v->rect(-$this->peau - 5, $this->ffl - 3, 60, $this->ffl + 3, self::NOIR, .05);
    }

    /** @return list<float> axes des solives, doublées sous les murs latéraux */
    protected function axesSolives(): array
    {
        return [...$this->c->solives, $this->c->solives[0] + 45, $this->c->solives[\count($this->c->solives) - 1] - 45];
    }

    /** Poutre IPE coupée, d'axe $axe, posée sur le dessous de l'acier. */
    protected function ipe(VuePlan $v, float $axe, string $fond = self::ACIER): void
    {
        $k = $this->c->cuve ?? throw new \LogicException('cuve');
        [$bas, $haut, $demi] = [$k->dessousAcier, $k->dessousAcier + $k->ipe, $k->aile / 2];
        $v->rect($axe - $demi, $bas, $axe + $demi, $bas + 8, $fond, .12);
        $v->rect($axe - $demi, $haut - 8, $axe + $demi, $haut, $fond, .12);
        $v->rect($axe - 2.65, $bas + 8, $axe + 2.65, $haut - 8, $fond, .12);
    }

    /**
     * Profil de la cuve, flancs arrondis, entre $debut et $fin (largeur ou longueur).
     *
     * @return list<array{0: float, 1: float}>
     */
    protected function profilCuve(float $debut, float $fin): array
    {
        $k = $this->c->cuve ?? throw new \LogicException('cuve');
        [$bas, $haut] = [$k->base, $k->base + $k->hauteur];
        $r = min(220, ($fin - $debut) * .15, $k->hauteur * .15);

        return [[$debut + $r, $bas], [$fin - $r, $bas], [$fin, $bas + $r], [$fin, $haut - $r], [$fin - $r, $haut], [$debut + $r, $haut], [$debut, $haut - $r], [$debut, $bas + $r]];
    }

    /** Fouille, cuve et rehausse en coupe ; $axe est l'abscisse du regard dans la vue. */
    protected function cuveCoupee(VuePlan $v, float $debut, float $fin, float $axe, float $marge): void
    {
        $k = $this->c->cuve ?? throw new \LogicException('cuve');
        $v->rect($debut - $marge, $k->fond, $fin + $marge, 0, self::GRAVIER, .3);
        $v->rect($debut - $marge, $k->fond, $fin + $marge, $k->base, self::REMBLAI, .15);
        $profil = $this->profilCuve($debut, $fin);
        $v->poly($profil, self::BLANC, .6, self::CUVE);
        $eau = $k->base + $k->hauteur * .75;
        $v->poly(array_map(static fn (array $p): array => [$p[0], min($p[1], $eau)], $profil), self::EAU, 0);
        $v->poly($profil, null, .6, self::CUVE);
        $r = $k->regardRayon;
        $v->rect($axe - $r, $k->base + $k->hauteur - 10, $axe + $r, FondationsCuve::COUVERCLE - 40, self::BLANC, .5, self::CUVE);
        $v->rect($axe - $r - 20, FondationsCuve::COUVERCLE - 40, $axe + $r + 20, FondationsCuve::COUVERCLE, self::CUVE, .2);
    }

    /** Cuve, regard et pieux vus de dessus. */
    protected function cuveDessus(VuePlan $v, bool $pieux = true): void
    {
        $k = $this->c->cuve ?? throw new \LogicException('cuve');
        $v->rect(-$k->largeur / 2, $k->y1, $k->largeur / 2, $k->y2, self::EAU, .35, self::CUVE);
        $v->cercle(0, $k->regardY, $k->regardRayon, self::BLANC, .3);
        if ($pieux) {
            foreach ($this->c->plotsY as $y) {
                foreach ($this->c->plotsX as $x) {
                    $v->cercle($x, $y, FondationsCuve::PIEU_RAYON + 20, self::CUVE, .1);
                }
            }
        }
    }

    /** Rampe démontable en coupe, avec son appui sur le plot ou sur la poutre acier. */
    protected function detailRampe(Feuille $f): void
    {
        $c = $this->c;
        $bas = -$this->peau - $c->rampe;
        $e = VuePlan::dans($f, [172, 34, 325, 75], [$bas - 150, -200, 420, $this->ffl], 20);
        $this->titre($f, 190, 115, 'plots.detail_rampe', $e);
        if (null === $c->cuve) {
            $e->rect(45 - $c->plot / 2, -200, 45 + $c->plot / 2, 50, self::BETON);
            $e->rect(-15, 50, 105, $c->dessousPoutre, Feuille::GRIS);
            $this->rampe($e);
            $e->rect(0, $c->dessousPoutre, 90, $c->dessousPoutre + $c->poutre, self::BOIS_COUPE);
        } else {
            $e->rect(45 - FondationsCuve::PIEU_RAYON, -200, 45 + FondationsCuve::PIEU_RAYON, $c->dessousPoutre - 12, self::ACIER, .2);
            $e->rect(-55, $c->dessousPoutre - 12, 145, $c->dessousPoutre, self::CUVE, .1);
            $this->rampe($e);
            $this->ipe($e, 45);
        }
        $e->rect(0, $this->ffl - CalculAbri::PANNEAU_SOL, 420, $this->ffl, self::PANNEAU);
        $this->seuil($e);
        $e->sol($bas - 150, 420);
        $e->coteH([$bas, -$this->peau], $e->y($this->ffl) + 6, $this->ffl);
        $e->coteV([0, $this->ffl], $e->x(420) + 3, 420);
        $h = $e->y($this->ffl);
        $e->repere(-$this->peau - $c->rampe * .27, $this->ffl * .73 - 14, $e->x(-$this->peau - $c->rampe * .27) - 30, $h + 24, $this->t('plots.rampe.platelage'));
        $e->repere(-$this->peau - $c->rampe * .2, $this->ffl * .8 - 100, $e->x(-$this->peau - $c->rampe * .2) - 30, $h + 18, $this->t('plots.rampe.lambourdes', ['nombre' => $c->lambourdes()]));
        $e->repere(-28, $this->ffl - 80, $e->x(-28) - 10, $h + 12, $this->t('plots.rampe.cale', ['peau' => self::mm($this->peau)]));
        $e->repere($bas + 100, -100, $e->x($bas + 100) + 8, $e->y(-200) - 6, $this->t('plots.rampe.longrine'));
        $e->repere($this->appuiRampe(), -40, $e->x($this->appuiRampe()) + 6, $e->y(-200) - 6, $this->t('plots.rampe.dallettes'));
        $this->note($f, 338, 100, 69, 'plots.rampe.notes', 4, 2.6, ['pente' => self::nombre($this->p->n('rampe_pente')), 'peau' => self::mm($this->peau)]);
    }
}
