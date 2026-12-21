<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/**
 * Maquette 3D de l'abri, tirée des mêmes cotes que les planches.
 *
 * Repère de `CalculAbri` (x en largeur, y en profondeur, porte côté y < 0), mais z compté depuis le sol.
 * Chaque pièce est un volume simple : la quincaillerie n'est pas dessinée.
 */
final class MaquetteAbri
{
    /** Calques, dans l'ordre d'affichage (`maison_patrimoine.abri.maquette.calques.*`). */
    public const CALQUES = ['terrain', 'fondations', 'plancher', 'ossature', 'osb', 'bardage', 'porte', 'charpente', 'toiture', 'rampe', 'engins'];

    /** Hauteur d'encombrement d'un engin, en millimètres. */
    private const HAUTEURS_ENGINS = ['velomobile' => 950, 'triporteur' => 1150, 'biporteur' => 1100, 'velo' => 1100];

    private const M = CalculAbri::MONTANT;

    private const BARDAGE = 21;

    private readonly Maquette $m;

    private readonly ParametresAbri $p;

    private readonly float $ffl;

    private readonly float $peau;

    private readonly int $osb;

    /** @param \Closure(string, array<string, scalar>=): string $texte traduit une clé de `maison_patrimoine.abri` */
    public function __construct(private readonly CalculAbri $c, private readonly \Closure $texte)
    {
        $this->m = new Maquette();
        $this->p = $c->parametres;
        $this->ffl = $this->p->n('plancher');
        $this->peau = $c->peau;
        $this->osb = $c->osbMurs;
        $this->terrain();
        $this->fondations();
        $this->plancher();
        $this->ossature();
        $this->peau();
        $this->porte();
        $this->charpente();
        $this->toiture();
        $this->rampe();
        $this->engins();
    }

    public function maquette(): Maquette
    {
        return $this->m;
    }

    /** @param array<string, scalar> $parametres */
    private function nom(string $piece, array $parametres = []): string
    {
        return ($this->texte)('maquette.pieces.'.$piece, $parametres);
    }

    /** Hauteur au-dessus du sol d'une cote comptée depuis le plancher fini. */
    private function z(float $depuisPlancher): float
    {
        return $this->ffl + $depuisPlancher;
    }

    private function terrain(): void
    {
        $c = $this->c;
        $marge = 1500;
        $this->m->boite('terrain', $this->nom('terrain'), 'terrain', -$c->demiToit - $marge, $c->demiToit + $marge, -$this->peau - $c->rampe - $marge, $c->toitArriere + $marge, -20, 0);
    }

    private function fondations(): void
    {
        $c = $this->c;
        $demi = $c->plot / 2;
        $fond = $this->p->n('fondation');
        foreach ($c->plotsX as $x) {
            foreach ($c->plotsY as $y) {
                $this->m->boite('fondations', $this->nom('plot', ['cote' => $c->plot]), 'beton', $x - $demi, $x + $demi, $y - $demi, $y + $demi, -$fond, 50);
                $this->m->boite('fondations', $this->nom('pied'), 'acier', $x - 60, $x + 60, $y - 60, $y + 60, 50, $c->dessousPoutre);
            }
        }
    }

    private function plancher(): void
    {
        $c = $this->c;
        $hx = $c->demiOssature;
        [$bas, $haut] = [$c->dessousPoutre, $c->dessousPoutre + $c->poutre];
        $poutre = $this->nom('poutre', ['section' => $c->poutre]);
        foreach ($c->plotsY as $y) {
            $this->m->boite('plancher', $poutre, 'bois_traite', -$hx, $hx, $y - 45, $y, $bas, $haut);
            $this->m->boite('plancher', $poutre, 'bois_traite', -$hx, $hx, $y, $y + 45, $bas, $haut);
        }
        $axes = [...$c->solives, -$hx + 67.5, $hx - 67.5];
        $solive = $this->nom('solive', ['section' => $c->poutre]);
        for ($i = 0; $i < \count($c->plotsY) - 1; ++$i) {
            foreach ($axes as $x) {
                $this->m->boite('plancher', $solive, 'bois_traite', $x - 22.5, $x + 22.5, $c->plotsY[$i] + 45, $c->plotsY[$i + 1] - 45, $bas, $haut);
            }
        }
        $this->m->boite('plancher', $this->nom('ctbx'), 'ctbx', -$hx, $hx, 0, $c->exterieurP, $this->ffl - CalculAbri::PANNEAU_SOL, $this->ffl);
    }

    private function ossature(): void
    {
        $c = $this->c;
        [$hx, $hr, $avant, $arriere] = [$c->demiOssature, $c->demiToit, $c->sabliereAvant, $c->sabliereArriere];
        [$brute, $hporte, $ext, $profondeur] = [$c->porteBrute / 2, $c->porteHauteurBrute, $c->exterieurP, $this->p->n('profondeur')];
        $b = fn (string $nom, float $x0, float $x1, float $y0, float $y1, float $z0, float $z1, string $matiere = 'bois') => $this->m->boite('ossature', $nom, $matiere, $x0, $x1, $y0, $y1, $this->z($z0), $this->z($z1));
        $montant = $this->nom('montant');
        foreach ([-1, 1] as $s) {
            $b($this->nom('lisse_basse'), $s * $brute, $s * $hx, 0, self::M, 0, 45, 'bois_traite');
            $b($this->nom('montant_court'), $s * $brute, $s * ($brute + 45), 0, self::M, 45, $hporte);
            foreach (\array_slice($c->montantsAvant, 1) as $x) {
                $b($montant, $s * $x - 22.5, $s * $x + 22.5, 0, self::M, 45, $avant - 90);
            }
        }
        $b($this->nom('linteau', ['section' => $c->linteau]), -$brute - 45, $brute + 45, 0, 90, $hporte, $hporte + $c->linteau);
        $b($this->nom('lisse_basse'), -$hx, $hx, $ext - self::M, $ext, 0, 45, 'bois_traite');
        foreach ($c->montantsArriere as $x) {
            $b($montant, $x - 22.5, $x + 22.5, $ext - self::M, $ext, 45, $arriere - 90);
        }
        foreach ([[0, $avant], [$ext - self::M, $arriere]] as [$y, $haut]) {
            foreach ([90, 45] as $dessous) {
                $b($this->nom('sabliere'), -$hr, $hr, $y, $y + self::M, $haut - $dessous, $haut - $dessous + 45);
            }
        }
        // Murs latéraux : entre les murs avant et arrière, sous la lisse haute rampante qui suit la pente.
        $sousLisse = fn (float $y): float => $this->z($c->sousFace($y) - 45);
        foreach ([-1, 1] as $s) {
            [$x0, $x1] = [$s * ($hx - self::M), $s * $hx];
            $b($this->nom('lisse_basse'), $x0, $x1, self::M, self::M + $profondeur, 0, 45, 'bois_traite');
            $this->m->prisme('ossature', $this->nom('lisse_rampante'), 'bois', $x0, $x1, self::M, self::M + $profondeur, $sousLisse, fn (float $y): float => $this->z($c->sousFace($y)));
            foreach ($c->montantsCote as $d) {
                $this->m->prisme('ossature', $this->nom('montant_cote'), 'bois', $x0, $x1, self::M + $d - 22.5, self::M + $d + 22.5, fn (): float => $this->z(45), $sousLisse);
            }
        }
    }

    /** OSB de contreventement puis bardage, avec l'ouverture de la porte. */
    private function peau(): void
    {
        $c = $this->c;
        [$hx, $hb, $ext, $brute] = [$c->demiOssature, $c->demiBardage, $c->exterieurP, $c->porteBrute / 2];
        $porte = $this->z($c->porteHauteurBrute);
        $sous = fn (float $y): float => $this->z($c->sousFace($y));
        $osb = $this->nom('osb', ['epaisseur' => $this->osb]);
        $basOsb = $this->ffl - CalculAbri::PANNEAU_SOL;
        // Avant et arrière : l'OSB ferme aussi la hauteur des chevrons, comme sur la coupe (planche 4).
        $chevrons = $c->chevronVertical();
        $this->facade('osb', $osb, 'osb', -$hx - $this->osb, $hx + $this->osb, -$this->osb, 0, $basOsb, $sous(-$this->osb) + $chevrons, $brute, $porte);
        $this->m->boite('osb', $osb, 'osb', -$hx - $this->osb, $hx + $this->osb, $ext, $ext + $this->osb, $basOsb, $sous($ext) + $chevrons);
        foreach ([-1, 1] as $s) {
            $this->m->prisme('osb', $osb, 'osb', $s * $hx, $s * ($hx + $this->osb), 0, $ext, fn (): float => $basOsb, $sous);
        }

        $bardage = $this->nom('bardage');
        $bas = $this->ffl - 60;
        $this->facade('bardage', $bardage, 'bardage', -$hb, $hb, -$this->peau, -$this->peau + self::BARDAGE, $bas, $sous(-$this->peau), $brute, $porte);
        $this->m->boite('bardage', $bardage, 'bardage', -$hb, $hb, $ext + $this->peau - self::BARDAGE, $ext + $this->peau, $bas, $sous($ext + $this->peau));
        foreach ([-1, 1] as $s) {
            $this->m->prisme('bardage', $bardage, 'bardage', $s * ($hb - self::BARDAGE), $s * $hb, -$this->peau, $ext + $this->peau, fn (): float => $bas, $sous);
        }
    }

    /** Panneau de façade avant percé de l'ouverture de la porte. */
    private function facade(string $calque, string $nom, string $matiere, float $x0, float $x1, float $y0, float $y1, float $bas, float $haut, float $demiPorte, float $hautPorte): void
    {
        $this->m->boite($calque, $nom, $matiere, $x0, -$demiPorte, $y0, $y1, $bas, $haut);
        $this->m->boite($calque, $nom, $matiere, $demiPorte, $x1, $y0, $y1, $bas, $haut);
        $this->m->boite($calque, $nom, $matiere, -$demiPorte, $demiPorte, $y0, $y1, $hautPorte, $haut);
    }

    private function porte(): void
    {
        $c = $this->c;
        [$brute, $libre, $hporte] = [$c->porteBrute / 2, $this->p->n('porte_largeur') / 2, $this->p->n('porte_hauteur')];
        $face = -$this->peau + self::BARDAGE;
        $dormant = $this->nom('dormant');
        foreach ([-1, 1] as $s) {
            $this->m->boite('porte', $dormant, 'bois', $s * ($brute - 45), $s * $brute, $face, self::M, $this->ffl, $this->z($c->porteHauteurBrute));
        }
        $this->m->boite('porte', $dormant, 'bois', -$brute, $brute, $face, self::M, $this->z($c->porteHauteurBrute - 45), $this->z($c->porteHauteurBrute));
        $largeur = 2 * $libre / $c->vantaux;
        foreach (2 === $c->vantaux ? [-1, 1] : [1] as $s) {
            $pivot = $s * $libre;
            $this->m->boite('porte', $this->nom('vantail'), 'porte', $pivot, $pivot - $s * ($largeur - 4), $face, $face + 45, $this->z(10), $this->z($hporte));
            foreach ([250, $hporte / 2, $hporte - 250] as $z) {
                $this->m->boite('porte', $this->nom('penture'), 'acier', $pivot, $pivot - $s * 600 * min(1, $largeur / 1000), $face - 5, $face, $this->z($z - 25), $this->z($z + 25));
            }
        }
        $poignee = 2 === $c->vantaux ? 40 : -$libre + 60;
        $this->m->boite('porte', $this->nom('serrure'), 'acier', $poignee, $poignee + 30, $face - 8, $face, $this->z(1000), $this->z(1200));
    }

    private function charpente(): void
    {
        $c = $this->c;
        $sous = fn (float $y): float => $this->z($c->sousFace($y));
        $dessus = fn (float $y): float => $this->z($c->sousFace($y) + $c->chevronVertical());
        $chevron = $this->nom('chevron', ['section' => $c->chevron]);
        foreach ($c->chevrons as $x) {
            $this->m->prisme('charpente', $chevron, 'bois', $x - 22.5, $x + 22.5, $c->toitAvant, $c->toitArriere, $sous, $dessus);
        }
        $entretoise = $this->nom('entretoise', ['section' => $c->chevron]);
        for ($i = 0; $i < \count($c->chevrons) - 1; ++$i) {
            foreach ([0, $c->exterieurP - 45] as $y) {
                $this->m->prisme('charpente', $entretoise, 'bois', $c->chevrons[$i] + 22.5, $c->chevrons[$i + 1] - 22.5, $y, $y + 45, $sous, $dessus);
            }
        }
        $this->m->prisme('charpente', $this->nom('osb_toit'), 'osb', -$c->demiToit, $c->demiToit, $c->toitAvant, $c->toitArriere, $dessus, fn (float $y): float => $this->z($c->dessusToit($y)));
    }

    private function toiture(): void
    {
        $c = $this->c;
        [$hr, $av, $ar] = [$c->demiToit, $c->toitAvant, $c->toitArriere];
        $toit = fn (float $y): float => $this->z($c->dessusToit($y));
        $epdm = fn (float $y): float => $toit($y) + 30;
        $this->m->prisme('toiture', $this->nom('epdm'), 'epdm', -$hr, $hr, $av, $ar, $toit, $epdm);
        $substrat = $this->p->n('substrat');
        $this->m->prisme('toiture', $this->nom('sedums', ['epaisseur' => (int) $substrat]), 'vegetal', -$hr + 100, $hr - 100, $av + 100, $ar - 200, $epdm, fn (float $y): float => $epdm($y) + $substrat);
        $gravier = $this->nom('gravier');
        foreach ([[-$hr, -$hr + 100, $av, $ar], [$hr - 100, $hr, $av, $ar], [-$hr + 100, $hr - 100, $av, $av + 100], [-$hr + 100, $hr - 100, $ar - 200, $ar]] as [$x0, $x1, $y0, $y1]) {
            $this->m->prisme('toiture', $gravier, 'gravier', $x0, $x1, $y0, $y1, $epdm, fn (float $y): float => $epdm($y) + 50);
        }
        $sous = fn (float $y): float => $this->z($c->sousFace($y));
        $releve = fn (float $y): float => $toit($y) + $c->releve;
        $bandeau = $this->nom('bandeau');
        $this->m->boite('toiture', $bandeau, 'bois', -$hr - 22, $hr + 22, $av - 22, $av, $sous($av), $releve($av));
        foreach ([-1, 1] as $s) {
            $this->m->prisme('toiture', $bandeau, 'bois', $s * $hr, $s * ($hr + 22), $av - 22, $ar, $sous, $releve);
        }
        $this->m->boite('toiture', $bandeau, 'bois', -$hr - 22, $hr + 22, $ar, $ar + 22, $sous($ar), $toit($ar));
        $z = $toit($ar) - 50;
        $this->m->cylindre('toiture', $this->nom('gouttiere'), 'zinc', [-$hr, $ar + 85, $z], [$hr, $ar + 85, $z], 60, 12);
        $x = $c->demiBardage + 50;
        $this->m->cylindre('toiture', $this->nom('descente'), 'zinc', [$x, $ar + 85, $z], [$x, $ar + 85, 0], 40, 12);
    }

    private function rampe(): void
    {
        $c = $this->c;
        [$brute, $debut, $fin] = [$c->porteBrute / 2, -$this->peau - $c->rampe, -$this->peau];
        $this->m->prisme('rampe', $this->nom('rampe', ['pente' => ParametresAbri::ecrire($this->p->n('rampe_pente'))]), 'rampe', -$brute, $brute, $debut, $fin,
            static fn (): float => 0.0, fn (float $y): float => max(5.0, $this->ffl * ($y - $debut) / ($fin - $debut)));
        $this->m->boite('rampe', $this->nom('longrine'), 'beton', -$brute, $brute, $debut - 60, $debut + 240, -200, 0);
    }

    /** Encombrement des engins, placés comme sur le plan au sol. */
    private function engins(): void
    {
        $engins = $this->p->engins();
        if ([] === $engins) {
            return;
        }
        [$largeur, $porte, $profondeur] = [$this->p->n('largeur'), $this->p->n('porte_largeur'), $this->p->n('profondeur')];
        $total = array_sum(array_column($engins, 'largeur'));
        $place = $total + 100 <= $porte ? $porte : max($largeur, $total + 100);
        $ecart = ($place - $total) / (\count($engins) + 1);
        $x = -$place / 2 + $ecart;
        foreach ($engins as $e) {
            $y = self::M + max(60, min(220, ($profondeur - $e['longueur']) / 2));
            $this->m->boite('engins', ($this->texte)('engins.'.$e['type']), 'engin', $x, $x + $e['largeur'], $y, $y + $e['longueur'], $this->ffl, $this->ffl + self::HAUTEURS_ENGINS[$e['type']]);
            $x += $e['largeur'] + $ecart;
        }
    }
}
