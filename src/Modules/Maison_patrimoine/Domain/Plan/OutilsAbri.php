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

    protected function feuille(int $numero, string $cle): Feuille
    {
        $titre = $this->t('planches.'.$cle);
        $f = new Feuille($titre);
        $f->rectangle(7, 7, 413, 290, null, .5);
        $f->ligne(7, 19, 413, 19, .35);
        $f->texte(11, 11.3, $this->t('titre', ['largeur' => self::nombre($this->largeur / 1000, 2), 'profondeur' => self::nombre($this->profondeur / 1000, 2)]), 4.2, true);
        $f->texte(92, 11.3, $titre, 4.2);
        $f->texte(300, 11.3, $this->t('cotes'), 3.2);
        $f->texte(409, 11.3, $this->t('planche', ['numero' => $numero, 'total' => PlanchesAbri::NOMBRE]), 3.6, true, 'droite');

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

    /** @param list<float> $axes plots vus en élévation */
    protected function plots(VuePlan $v, array $axes): void
    {
        $sous = $this->c->dessousPoutre;
        $demi = $this->c->plot / 2;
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
}
