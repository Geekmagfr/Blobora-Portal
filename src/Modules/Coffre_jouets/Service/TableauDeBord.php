<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Service;

use Blobora\Core\Kernel\Traducteur;
use Blobora\Modules\Coffre_jouets\Domain\Montant;
use Blobora\Modules\Coffre_jouets\Domain\Statistiques;
use Blobora\Modules\Coffre_jouets\Infrastructure\CoffreDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;

/**
 * Tableau de bord et comparateur (SPECIFICATION §4.6). Lit les jouets hors corbeille,
 * applique les critères à cocher et prépare indicateurs, podium, duel et graphiques,
 * chacun avec son tableau des valeurs (affiché sous le graphique et exportable en CSV).
 *
 * Réservé à `coffre_jouets.montants` : le contrôleur le vérifie avant tout appel.
 */
final class TableauDeBord
{
    public const MESURES = ['montant', 'indicatif', 'nombre'];

    public const DIMENSIONS = ['proche', 'enfant', 'mode'];

    public const GRAPHIQUES = ['proches', 'comparaison', 'occasions', 'modes', 'chronologie'];

    public function __construct(
        private readonly JouetDepot $jouets,
        private readonly CoffreDepot $coffres,
        private readonly Proches $proches,
        private readonly Traducteur $traducteur,
    ) {
    }

    /**
     * Critères lus dans l'adresse ; toute valeur inconnue est écartée.
     *
     * @param \Closure(string, mixed=): mixed $query
     *
     * @return array{coffres: list<int>, annees: list<string>, occasions: list<string>, modes: list<string>, tous: bool, mesure: string, empile: bool, dimension: string, periode: string, duel_a: ?int, duel_b: ?int}
     */
    public static function criteres(\Closure $query): array
    {
        $liste = static function (string $nom) use ($query): array {
            $v = $query($nom, []);

            return array_values(array_unique(array_filter(\is_array($v) ? $v : [$v], 'is_string')));
        };
        $choix = static function (string $nom, array $permis, string $defaut) use ($query): string {
            $v = $query($nom, $defaut);

            return \is_string($v) && \in_array($v, $permis, true) ? $v : $defaut;
        };
        $tiers = static function (string $nom) use ($query): ?int {
            $v = $query($nom, '');

            return \is_string($v) && 1 === preg_match('/^[1-9]\d{0,18}$/', $v) ? (int) $v : null;
        };

        return [
            'coffres' => array_values(array_map('intval', array_filter($liste('coffre'), static fn (string $c): bool => 1 === preg_match('/^[1-9]\d{0,18}$/', $c)))),
            'annees' => array_values(array_filter($liste('annee'), static fn (string $a): bool => Statistiques::INCONNUE === $a || 1 === preg_match('/^(19|20)\d{2}$/', $a))),
            'occasions' => array_values(array_intersect($liste('occasion'), Statistiques::OCCASIONS)),
            'modes' => array_values(array_intersect($liste('mode'), Statistiques::MODES)),
            'tous' => 'tous' === $query('statut', ''),
            'mesure' => $choix('mesure', self::MESURES, 'montant'),
            'empile' => '1' === $query('empile', ''),
            'dimension' => $choix('dimension', self::DIMENSIONS, 'proche'),
            'periode' => $choix('periode', ['annee', 'mois'], 'annee'),
            'duel_a' => $tiers('duel_a'),
            'duel_b' => $tiers('duel_b'),
        ];
    }

    /**
     * Tout le contenu du tableau de bord pour ces critères.
     *
     * @param array<string, mixed> $c critères lus par criteres()
     *
     * @return array<string, mixed>
     */
    public function construire(array $c): array
    {
        $toutes = $this->lignes();
        $lignes = Statistiques::filtrer($toutes, $c);
        $coffres = [];
        foreach ($this->coffres->tous(true) as $coffre) {
            $coffres[(int) $coffre['id']] = ['id' => (int) $coffre['id'], 'nom' => (string) $coffre['nom'], 'couleur' => (string) $coffre['couleur'], 'actif' => (bool) $coffre['actif']];
        }
        // Coffres affichés : ceux cochés, sinon ceux qui ont au moins un jouet retenu.
        $presents = array_values(array_unique(array_map(static fn (array $l): int => $l['coffre'], $lignes)));
        $affiches = [] !== $c['coffres'] ? $c['coffres'] : $presents;
        $affiches = array_values(array_filter($affiches, static fn (int $id): bool => isset($coffres[$id])));
        usort($affiches, static fn (int $a, int $b): int => strcasecmp($coffres[$a]['nom'], $coffres[$b]['nom']));

        $contributions = Statistiques::contributions($lignes);
        $noms = $this->nomsProches($contributions);
        $mesureClassement = 'nombre' === $c['mesure'] ? 'nombre' : ('indicatif' === $c['mesure'] ? 'indicatif' : 'montant');
        $podium = Statistiques::podium($contributions, $mesureClassement);
        $podiums = [];
        foreach ($affiches as $id) {
            $p = Statistiques::podium($contributions, $mesureClassement, $id);
            if ([] !== $p) {
                $podiums[$id] = $p;
            }
        }
        $duel = null;
        if (null !== $c['duel_a'] && null !== $c['duel_b'] && $c['duel_a'] !== $c['duel_b'] && isset($noms[$c['duel_a']], $noms[$c['duel_b']])) {
            $duel = Statistiques::duel($contributions, $c['duel_a'], $c['duel_b'], $affiches, $mesureClassement);
        }
        $annees = array_values(array_unique(array_map(static fn (array $l): string => null === $l['date'] ? Statistiques::INCONNUE : substr($l['date'], 0, 4), $toutes)));
        rsort($annees);

        return [
            'criteres' => $c,
            'indicateurs' => Statistiques::indicateurs($lignes),
            'coffres' => $coffres,
            'affiches' => $affiches,
            'noms' => $noms,
            'podium' => $podium,
            'podiums' => $podiums,
            'duel' => $duel,
            'mesure_classement' => $mesureClassement,
            'annees' => $annees,
            'graphiques' => $this->graphiques($c, $lignes, $contributions, $noms, $coffres, $affiches),
        ];
    }

    /**
     * Tableau des valeurs d'un graphique, pour l'export CSV.
     *
     * @param array<string, mixed> $c
     *
     * @return array{titre: string, entetes: list<string>, lignes: list<list<array{v: int|string|null, type: string}>>}|null
     */
    public function tableau(array $c, string $graphique): ?array
    {
        return $this->construire($c)['graphiques'][$graphique]['tableau'] ?? null;
    }

    /**
     * @return list<array{id: int, coffre: int, prix: ?int, indicatif: ?int, mode: ?string, occasion: ?string, date: ?string, possession: bool, direct: bool, proches: list<array{id: int, part: ?int}>}>
     */
    private function lignes(): array
    {
        $jouets = $this->jouets->toutes([['j.supprime_le IS NULL'], []]);
        $proches = $this->jouets->prochesDe(array_map(static fn (array $j): int => (int) $j['id'], $jouets));
        $lignes = [];
        foreach ($jouets as $j) {
            $id = (int) $j['id'];
            $lignes[] = [
                'id' => $id,
                'coffre' => (int) $j['coffre_id'],
                'prix' => Montant::depuisBase($j['prix_acquisition']),
                'indicatif' => Montant::depuisBase($j['prix_indicatif']),
                'mode' => \in_array($j['mode_acquisition'], ['neuf', 'occasion'], true) ? (string) $j['mode_acquisition'] : null,
                'occasion' => null === $j['occasion_code'] ? null : (string) $j['occasion_code'],
                'date' => null === $j['obtention_date'] ? null : (string) $j['obtention_date'],
                'possession' => \in_array($j['statut_cache'], ['en_possession', 'prete'], true),
                'direct' => 1 === (int) $j['achat_direct'],
                'proches' => array_map(static fn (array $p): array => ['id' => (int) $p['tiers_id'], 'part' => $p['part']], $proches[$id] ?? []),
            ];
        }

        return $lignes;
    }

    /**
     * @param array<int|string, mixed> $contributions
     *
     * @return array<int|string, string>
     */
    private function nomsProches(array $contributions): array
    {
        $noms = [];
        foreach (array_keys($contributions) as $cle) {
            $noms[$cle] = match ($cle) {
                Statistiques::DIRECT => $this->traducteur->t('coffre_jouets.jouets.achat_direct'),
                Statistiques::INCONNUE => $this->traducteur->t('coffre_jouets.jouets.origine_inconnue'),
                default => $this->proches->nom((int) $cle) ?? $this->traducteur->t('coffre_jouets.tableau.proche_retire'),
            };
        }
        // Les proches choisis pour le duel restent proposés même s'ils n'ont rien offert dans la sélection.
        foreach ($this->proches->choix() as $p) {
            $noms[$p['id']] ??= $p['nom'];
        }

        return $noms;
    }

    /**
     * @param array<string, mixed> $c
     * @param list<array<string, mixed>> $lignes
     * @param array<int|string, array{montant: int, indicatif: int, nombre: int, coffres: array<int, array{montant: int, indicatif: int, nombre: int}>}> $contributions
     * @param array<int|string, string> $noms
     * @param array<int, array{id: int, nom: string, couleur: string, actif: bool}> $coffres
     * @param list<int> $affiches
     *
     * @return array<string, array<string, mixed>>
     */
    private function graphiques(array $c, array $lignes, array $contributions, array $noms, array $coffres, array $affiches): array
    {
        $t = $this->traducteur->t(...);
        $mesure = $c['mesure'];
        $type = 'nombre' === $mesure ? 'nombre' : 'euro';
        $g = [];

        // 1. Proches × enfants (barres groupées ou empilées).
        $cles = array_keys($contributions);
        usort($cles, static fn (int|string $a, int|string $b): int => [\is_string($a), $contributions[$b][$mesure]] <=> [\is_string($b), $contributions[$a][$mesure]]);
        $groupes = [];
        $lignesTableau = [];
        foreach ($cles as $cle) {
            $barres = [];
            $cellules = [['v' => $noms[$cle], 'type' => 'texte']];
            foreach ($affiches as $id) {
                $v = $contributions[$cle]['coffres'][$id][$mesure] ?? 0;
                $barres[] = ['libelle' => $coffres[$id]['nom'], 'valeur' => $v, 'couleur' => $coffres[$id]['couleur']];
                $cellules[] = ['v' => $v, 'type' => $type];
            }
            $total = array_sum(array_column($barres, 'valeur'));
            $cellules[] = ['v' => $total, 'type' => $type];
            $groupes[] = ['libelle' => $noms[$cle], 'barres' => $barres, 'total' => $total];
            $lignesTableau[] = $cellules;
        }
        $g['proches'] = [
            'titre' => $t('coffre_jouets.tableau.graphiques.proches', ['mesure' => $t('coffre_jouets.tableau.mesures.'.$mesure)]),
            'type' => $type, 'groupes' => $groupes, 'empile' => $c['empile'],
            'tableau' => ['titre' => $t('coffre_jouets.tableau.graphiques.proches', ['mesure' => $t('coffre_jouets.tableau.mesures.'.$mesure)]),
                'entetes' => [$t('coffre_jouets.tableau.colonnes.proche'), ...array_map(static fn (int $id): string => $coffres[$id]['nom'], $affiches), $t('coffre_jouets.tableau.colonnes.total')],
                'lignes' => $lignesTableau],
        ];

        // 2. Dépensé / prix indicatif par proche, par enfant ou par mode.
        $dimension = $c['dimension'];
        $paires = [];
        if ('proche' === $dimension) {
            foreach ($cles as $cle) {
                $paires[] = [$noms[$cle], $contributions[$cle]['montant'], $contributions[$cle]['indicatif']];
            }
        } else {
            foreach (Statistiques::parDimension($lignes, $dimension) as $cle => $v) {
                $libelle = 'mode' === $dimension ? $t('coffre_jouets.tableau.modes.'.$cle) : ($coffres[(int) $cle]['nom'] ?? '?');
                $paires[] = [$libelle, $v['depense'], $v['indicatif']];
            }
        }
        $titre = $t('coffre_jouets.tableau.graphiques.comparaison', ['dimension' => $t('coffre_jouets.tableau.dimensions.'.$dimension)]);
        $g['comparaison'] = [
            'titre' => $titre, 'type' => 'euro',
            'groupes' => array_map(static fn (array $p): array => ['libelle' => $p[0], 'total' => null, 'barres' => [
                ['libelle' => $t('coffre_jouets.tableau.mesures.montant'), 'valeur' => $p[1], 'couleur' => '#1d4b7a'],
                ['libelle' => $t('coffre_jouets.tableau.mesures.indicatif'), 'valeur' => $p[2], 'couleur' => '#9a4d00'],
            ]], $paires),
            'empile' => false,
            'tableau' => ['titre' => $titre, 'entetes' => [$t('coffre_jouets.tableau.dimensions.'.$dimension), $t('coffre_jouets.tableau.mesures.montant'), $t('coffre_jouets.tableau.mesures.indicatif')],
                'lignes' => array_map(static fn (array $p): array => [['v' => $p[0], 'type' => 'texte'], ['v' => $p[1], 'type' => 'euro'], ['v' => $p[2], 'type' => 'euro']], $paires)],
        ];

        // 3 et 4. Anneaux : dépenses par occasion, neuf / occasion.
        $couleurs = ['#2f6f5e', '#be185d', '#6d28d9', '#4b5563'];
        $parts = [];
        foreach (Statistiques::parOccasion($lignes) as $groupe => $v) {
            $parts[] = ['libelle' => $t('coffre_jouets.tableau.occasions.'.$groupe), 'valeur' => $v['depense'], 'nombre' => $v['nombre']];
        }
        $g['occasions'] = $this->anneau($t('coffre_jouets.tableau.graphiques.occasions'), $parts, $couleurs);
        $parts = [];
        foreach (Statistiques::parDimension($lignes, 'mode') as $cle => $v) {
            $parts[] = ['libelle' => $t('coffre_jouets.tableau.modes.'.$cle), 'valeur' => $v['depense'], 'nombre' => $v['nombre']];
        }
        $g['modes'] = $this->anneau($t('coffre_jouets.tableau.graphiques.modes'), $parts, ['#1d4b7a', '#9a4d00', '#4b5563']);

        // 5. Chronologie par enfant.
        $mesureCourbe = 'nombre' === $mesure ? 'nombre' : 'montant';
        $chrono = Statistiques::chronologie($lignes, $c['periode']);
        $periodes = array_keys($chrono);
        $series = [];
        foreach ($affiches as $id) {
            $series[] = ['libelle' => $coffres[$id]['nom'], 'couleur' => $coffres[$id]['couleur'],
                'valeurs' => array_map(static fn (string $p): int => $chrono[$p][$id][$mesureCourbe] ?? 0, $periodes)];
        }
        $titre = $t('coffre_jouets.tableau.graphiques.chronologie', ['mesure' => $t('coffre_jouets.tableau.mesures.'.$mesureCourbe)]);
        $g['chronologie'] = [
            'titre' => $titre, 'type' => 'nombre' === $mesureCourbe ? 'nombre' : 'euro', 'periodes' => array_map('strval', $periodes), 'series' => $series,
            'tableau' => ['titre' => $titre, 'entetes' => [$t('coffre_jouets.tableau.colonnes.periode'), ...array_column($series, 'libelle')],
                'lignes' => array_map(static fn (int $i, string $p): array => [['v' => $p, 'type' => 'texte'], ...array_map(static fn (array $s): array => ['v' => $s['valeurs'][$i], 'type' => 'nombre' === $mesureCourbe ? 'nombre' : 'euro'], $series)],
                    array_keys($periodes), array_map('strval', $periodes))],
        ];

        return $g;
    }

    /**
     * Anneau : arcs calculés ici (longueurs sur un cercle de circonférence 100).
     *
     * @param list<array{libelle: string, valeur: int, nombre: int}> $parts
     * @param list<string> $couleurs
     *
     * @return array<string, mixed>
     */
    private function anneau(string $titre, array $parts, array $couleurs): array
    {
        $total = array_sum(array_column($parts, 'valeur'));
        $debut = 0.0;
        $arcs = [];
        foreach ($parts as $i => $p) {
            $longueur = $total > 0 ? $p['valeur'] * 100 / $total : 0.0;
            $arcs[] = $p + ['couleur' => $couleurs[$i % \count($couleurs)], 'longueur' => round($longueur, 3), 'debut' => round($debut, 3),
                'pourcentage' => $total > 0 ? (int) round($p['valeur'] * 100 / $total) : 0];
            $debut += $longueur;
        }

        return [
            'titre' => $titre, 'type' => 'euro', 'arcs' => $arcs, 'total' => $total,
            'tableau' => ['titre' => $titre,
                'entetes' => [$this->traducteur->t('coffre_jouets.tableau.colonnes.groupe'), $this->traducteur->t('coffre_jouets.tableau.mesures.montant'), $this->traducteur->t('coffre_jouets.tableau.colonnes.part'), $this->traducteur->t('coffre_jouets.tableau.mesures.nombre')],
                'lignes' => array_map(static fn (array $a): array => [['v' => $a['libelle'], 'type' => 'texte'], ['v' => $a['valeur'], 'type' => 'euro'], ['v' => $a['pourcentage'].' %', 'type' => 'texte'], ['v' => $a['nombre'], 'type' => 'nombre']], $arcs)],
        ];
    }
}
