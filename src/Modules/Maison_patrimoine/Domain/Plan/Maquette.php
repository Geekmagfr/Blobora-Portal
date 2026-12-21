<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/**
 * Scène 3D faite de volumes convexes rangés en calques : triangles en millimètres, z vers le haut.
 * Elle s'écrit en COLLADA 1.4.1 (importé par SketchUp, Blender, FreeCAD…) ou en données pour la visionneuse du portail.
 */
final class Maquette
{
    /** Matière => couleur et opacité. */
    public const MATIERES = [
        'bois' => ['#ecd2a4', 1.0], 'bois_traite' => ['#c9a46a', 1.0], 'osb' => ['#e9d39b', 1.0], 'ctbx' => ['#b98a52', 1.0],
        'bardage' => ['#d9a967', 1.0], 'porte' => ['#b9864a', 1.0], 'acier' => ['#8d9aa1', 1.0], 'beton' => ['#bfc4c6', 1.0],
        'epdm' => ['#2b2b2b', 1.0], 'vegetal' => ['#7fae55', 1.0], 'gravier' => ['#d5d8d9', 1.0], 'zinc' => ['#aab4b8', 1.0],
        'rampe' => ['#cfae7c', 1.0], 'terrain' => ['#9bbf72', .35], 'engin' => ['#5b8def', .35],
        'cuve' => ['#3f4a4f', 1.0], 'trappe' => ['#c96f55', 1.0], 'tuyau' => ['#2f7fa8', 1.0], 'maison' => ['#e4dccd', .6],
    ];

    /** @var array<string, list<array{nom: string, matiere: string, triangles: list<array{0: array{float, float, float}, 1: array{float, float, float}, 2: array{float, float, float}}>}>> calque => pièces */
    private array $calques = [];

    /**
     * Volume convexe défini par des anneaux de même taille (fond, …, dessus), faces tournées vers l'extérieur.
     *
     * @param list<list<array{float, float, float}>> $anneaux
     */
    public function solide(string $calque, string $nom, string $matiere, array $anneaux): void
    {
        if (!isset(self::MATIERES[$matiere]) || \count($anneaux) < 2) {
            throw new \InvalidArgumentException($matiere);
        }
        $points = array_merge(...$anneaux);
        $centre = [0.0, 0.0, 0.0];
        foreach ($points as $p) {
            for ($i = 0; $i < 3; ++$i) {
                $centre[$i] += $p[$i] / \count($points);
            }
        }
        $triangles = [];
        $ajouter = static function (array $a, array $b, array $c) use ($centre, &$triangles): void {
            $u = [$b[0] - $a[0], $b[1] - $a[1], $b[2] - $a[2]];
            $v = [$c[0] - $a[0], $c[1] - $a[1], $c[2] - $a[2]];
            $n = [$u[1] * $v[2] - $u[2] * $v[1], $u[2] * $v[0] - $u[0] * $v[2], $u[0] * $v[1] - $u[1] * $v[0]];
            if (abs($n[0]) + abs($n[1]) + abs($n[2]) < 1e-9) {
                return;
            }
            $triangles[] = $n[0] * ($a[0] - $centre[0]) + $n[1] * ($a[1] - $centre[1]) + $n[2] * ($a[2] - $centre[2]) < 0 ? [$a, $c, $b] : [$a, $b, $c];
        };
        foreach ([$anneaux[0], $anneaux[\count($anneaux) - 1]] as $face) {
            for ($i = 1; $i < \count($face) - 1; ++$i) {
                $ajouter($face[0], $face[$i], $face[$i + 1]);
            }
        }
        for ($k = 0; $k < \count($anneaux) - 1; ++$k) {
            [$bas, $haut] = [$anneaux[$k], $anneaux[$k + 1]];
            $n = \count($bas);
            for ($i = 0; $i < $n; ++$i) {
                $j = ($i + 1) % $n;
                $ajouter($bas[$i], $bas[$j], $haut[$j]);
                $ajouter($bas[$i], $haut[$j], $haut[$i]);
            }
        }
        $this->calques[$calque][] = ['nom' => $nom, 'matiere' => $matiere, 'triangles' => $triangles];
    }

    /** Pavé droit. */
    public function boite(string $calque, string $nom, string $matiere, float $x0, float $x1, float $y0, float $y1, float $z0, float $z1): void
    {
        $this->prisme($calque, $nom, $matiere, $x0, $x1, $y0, $y1, static fn (): float => $z0, static fn (): float => $z1);
    }

    /**
     * Pièce à section rectangulaire en plan, fond et dessus fonction de la profondeur y (pente du toit, tête biaise d'un montant).
     *
     * @param \Closure(float): float $bas
     * @param \Closure(float): float $haut
     */
    public function prisme(string $calque, string $nom, string $matiere, float $x0, float $x1, float $y0, float $y1, \Closure $bas, \Closure $haut): void
    {
        [$x0, $x1] = [min($x0, $x1), max($x0, $x1)];
        [$y0, $y1] = [min($y0, $y1), max($y0, $y1)];
        $plan = [[$x0, $y0], [$x1, $y0], [$x1, $y1], [$x0, $y1]];
        $this->solide($calque, $nom, $matiere, [
            array_map(static fn (array $p): array => [$p[0], $p[1], $bas($p[1])], $plan),
            array_map(static fn (array $p): array => [$p[0], $p[1], $haut($p[1])], $plan),
        ]);
    }

    /**
     * Cylindre d'axe quelconque.
     *
     * @param array{float, float, float} $debut
     * @param array{float, float, float} $fin
     */
    public function cylindre(string $calque, string $nom, string $matiere, array $debut, array $fin, float $rayon, int $cotes = 16): void
    {
        $axe = [$fin[0] - $debut[0], $fin[1] - $debut[1], $fin[2] - $debut[2]];
        $longueur = sqrt($axe[0] ** 2 + $axe[1] ** 2 + $axe[2] ** 2);
        $axe = array_map(static fn (float $a): float => $a / $longueur, $axe);
        $ref = abs($axe[2]) < .9 ? [0, 0, 1] : [1, 0, 0];
        $u = [$axe[1] * $ref[2] - $axe[2] * $ref[1], $axe[2] * $ref[0] - $axe[0] * $ref[2], $axe[0] * $ref[1] - $axe[1] * $ref[0]];
        $nu = sqrt($u[0] ** 2 + $u[1] ** 2 + $u[2] ** 2);
        $u = array_map(static fn (float $a): float => $a / $nu, $u);
        $v = [$axe[1] * $u[2] - $axe[2] * $u[1], $axe[2] * $u[0] - $axe[0] * $u[2], $axe[0] * $u[1] - $axe[1] * $u[0]];
        $anneau = static function (array $c) use ($u, $v, $rayon, $cotes): array {
            $points = [];
            for ($k = 0; $k < $cotes; ++$k) {
                [$co, $si] = [cos(2 * M_PI * $k / $cotes), sin(2 * M_PI * $k / $cotes)];
                $points[] = [$c[0] + $rayon * ($co * $u[0] + $si * $v[0]), $c[1] + $rayon * ($co * $u[1] + $si * $v[1]), $c[2] + $rayon * ($co * $u[2] + $si * $v[2])];
            }

            return $points;
        };
        $this->solide($calque, $nom, $matiere, [$anneau($debut), $anneau($fin)]);
    }

    /** @return list<string> calques dans l'ordre de création */
    public function calques(): array
    {
        return array_keys($this->calques);
    }

    public function pieces(): int
    {
        return array_sum(array_map('count', $this->calques));
    }

    public function triangles(): int
    {
        $total = 0;
        foreach ($this->calques as $pieces) {
            foreach ($pieces as $p) {
                $total += \count($p['triangles']);
            }
        }

        return $total;
    }

    /** @return array{0: array{float, float, float}, 1: array{float, float, float}} coins minimal et maximal */
    public function encombrement(): array
    {
        $min = [INF, INF, INF];
        $max = [-INF, -INF, -INF];
        foreach ($this->calques as $pieces) {
            foreach ($pieces as $p) {
                foreach ($p['triangles'] as $t) {
                    foreach ($t as $point) {
                        for ($i = 0; $i < 3; ++$i) {
                            $min[$i] = min($min[$i], $point[$i]);
                            $max[$i] = max($max[$i], $point[$i]);
                        }
                    }
                }
            }
        }

        return [$min, $max];
    }

    /**
     * Données de la visionneuse : un maillage par calque et par matière, coordonnées au dixième de millimètre.
     *
     * @param \Closure(string): string $nomCalque
     *
     * @return array{unite: string, pieces: int, matieres: array<string, array{couleur: string, opacite: float}>, calques: list<array{cle: string, nom: string, maillages: list<array{matiere: string, positions: list<float>}>}>}
     */
    public function donnees(\Closure $nomCalque): array
    {
        $calques = [];
        $utilisees = [];
        foreach ($this->calques as $cle => $pieces) {
            $parMatiere = [];
            foreach ($pieces as $p) {
                foreach ($p['triangles'] as $t) {
                    foreach ($t as $point) {
                        foreach ($point as $c) {
                            $parMatiere[$p['matiere']][] = round($c, 1);
                        }
                    }
                }
            }
            $maillages = [];
            foreach ($parMatiere as $matiere => $positions) {
                $utilisees[$matiere] = true;
                $maillages[] = ['matiere' => $matiere, 'positions' => $positions];
            }
            $calques[] = ['cle' => $cle, 'nom' => $nomCalque($cle), 'maillages' => $maillages];
        }
        $matieres = [];
        foreach (array_intersect_key(self::MATIERES, $utilisees) as $nom => [$couleur, $opacite]) {
            $matieres[$nom] = ['couleur' => $couleur, 'opacite' => $opacite];
        }

        return ['unite' => 'mm', 'pieces' => $this->pieces(), 'matieres' => $matieres, 'calques' => $calques];
    }

    /**
     * Fichier COLLADA 1.4.1 : un nœud par calque, un nœud nommé par pièce, une matière par couleur.
     *
     * @param \Closure(string): string $nomCalque
     */
    public function collada(string $titre, \Closure $nomCalque): string
    {
        $x = static fn (string $texte): string => htmlspecialchars($texte, \ENT_XML1 | \ENT_QUOTES, 'UTF-8');
        $nombre = static fn (float $v): string => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
        [$effets, $matieres, $geometries, $noeuds] = [[], [], [], []];
        foreach (self::MATIERES as $nom => [$couleur, $opacite]) {
            [$r, $v, $b] = array_map(static fn (string $h): string => number_format(hexdec($h) / 255, 3, '.', ''), str_split(substr($couleur, 1), 2));
            $effets[] = '<effect id="fx-'.$nom.'"><profile_COMMON><technique sid="commun"><lambert><diffuse><color>'.$r.' '.$v.' '.$b.' 1</color></diffuse>'
                .'<transparent opaque="A_ONE"><color>1 1 1 1</color></transparent><transparency><float>'.$opacite.'</float></transparency></lambert></technique></profile_COMMON></effect>';
            $matieres[] = '<material id="mat-'.$nom.'" name="'.$nom.'"><instance_effect url="#fx-'.$nom.'"/></material>';
        }
        $n = 0;
        foreach ($this->calques as $cle => $pieces) {
            $enfants = '';
            foreach ($pieces as $p) {
                ++$n;
                $points = \count($p['triangles']) * 3;
                $positions = [];
                foreach ($p['triangles'] as $t) {
                    foreach ($t as $point) {
                        $positions[] = $nombre($point[0]).' '.$nombre($point[1]).' '.$nombre($point[2]);
                    }
                }
                $geometries[] = '<geometry id="g'.$n.'" name="'.$x($p['nom']).'"><mesh><source id="g'.$n.'-p"><float_array id="g'.$n.'-pa" count="'.(3 * $points).'">'.implode(' ', $positions).'</float_array>'
                    .'<technique_common><accessor source="#g'.$n.'-pa" count="'.$points.'" stride="3"><param name="X" type="float"/><param name="Y" type="float"/><param name="Z" type="float"/></accessor></technique_common></source>'
                    .'<vertices id="g'.$n.'-v"><input semantic="POSITION" source="#g'.$n.'-p"/></vertices>'
                    .'<triangles count="'.\count($p['triangles']).'" material="m"><input semantic="VERTEX" source="#g'.$n.'-v" offset="0"/><p>'.implode(' ', range(0, $points - 1)).'</p></triangles></mesh></geometry>';
                $enfants .= '<node id="n'.$n.'" name="'.$x($p['nom']).'"><instance_geometry url="#g'.$n.'"><bind_material><technique_common>'
                    .'<instance_material symbol="m" target="#mat-'.$p['matiere'].'"/></technique_common></bind_material></instance_geometry></node>';
            }
            $noeuds[] = '<node id="calque-'.$x($cle).'" name="'.$x($nomCalque($cle)).'">'.$enfants.'</node>';
        }

        return '<?xml version="1.0" encoding="utf-8"?>'."\n"
            .'<COLLADA xmlns="http://www.collada.org/2005/11/COLLADASchema" version="1.4.1">'
            .'<asset><contributor><authoring_tool>Blobora — Maison &amp; Patrimoine</authoring_tool></contributor><unit name="millimeter" meter="0.001"/><up_axis>Z_UP</up_axis></asset>'
            .'<library_effects>'.implode('', $effets).'</library_effects><library_materials>'.implode('', $matieres).'</library_materials>'
            .'<library_geometries>'.implode('', $geometries).'</library_geometries>'
            .'<library_visual_scenes><visual_scene id="scene" name="'.$x($titre).'"><node id="maquette" name="'.$x($titre).'">'.implode('', $noeuds).'</node></visual_scene></library_visual_scenes>'
            .'<scene><instance_visual_scene url="#scene"/></scene></COLLADA>'."\n";
    }
}
