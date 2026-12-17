<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Domain\Champ\DefinitionChamp;
use Blobora\Core\Domain\Champ\TypeChamp;
use Blobora\Modules\Maison_patrimoine\Domain\EtatChantier;

/**
 * Filtres de la liste des chantiers (SPECIFICATION §4.2.3), reflétés dans l'adresse :
 * état, type de travaux, pièce, année, jalon en retard, recherche et champs personnalisés
 * filtrables. Toutes les valeurs passent par des paramètres préparés.
 */
final class FiltresChantiers
{
    /**
     * @param callable(string): mixed $lire lecture d'un paramètre de l'adresse
     *
     * @return array{q: string, etat: string, type: string, piece: string, annee: string, retard: string}
     */
    public static function lire(callable $lire): array
    {
        $nombre = static fn (mixed $v): string => \is_string($v) && 1 === preg_match('/^[1-9]\d{0,17}$/', $v) ? $v : '';
        $q = $lire('q');
        $etat = $lire('etat');

        return [
            'q' => \is_string($q) ? mb_substr(trim($q), 0, 100) : '',
            'etat' => \is_string($etat) && null !== EtatChantier::tryFrom($etat) ? $etat : '',
            'type' => $nombre($lire('type')),
            'piece' => $nombre($lire('piece')),
            'annee' => $nombre($lire('annee')),
            'retard' => '1' === $lire('retard') ? '1' : '',
        ];
    }

    /**
     * @param array<string, string> $f
     *
     * @return array{0: list<string>, 1: array<string, mixed>}
     */
    public static function conditions(array $f, string $aujourdhui = ''): array
    {
        $where = [];
        $parametres = [];
        if ('' !== ($f['q'] ?? '')) {
            $motif = '%'.addcslashes($f['q'], '\\%_').'%';
            $where[] = '(c.titre LIKE :q1 OR c.description LIKE :q2)';
            $parametres += ['q1' => $motif, 'q2' => $motif];
        }
        foreach (['etat' => 'c.etat = :etat', 'type' => 'c.type_id = :type', 'annee' => ChantierDepot::ANNEE.' = :annee',
            'piece' => 'EXISTS (SELECT 1 FROM maison_patrimoine_chantiers_pieces cp WHERE cp.chantier_id = c.id AND cp.piece_id = :piece)'] as $cle => $condition) {
            if ('' !== ($f[$cle] ?? '')) {
                $where[] = $condition;
                $parametres[$cle] = $f[$cle];
            }
        }
        if ('1' === ($f['retard'] ?? '')) {
            $where[] = "c.etat IN ('envisage', 'en_cours') AND EXISTS (SELECT 1 FROM maison_patrimoine_jalons j WHERE j.chantier_id = c.id AND j.fin_reelle IS NULL AND j.date_prevue < :jour)";
            $parametres['jour'] = $aujourdhui;
        }

        return [$where, $parametres];
    }

    /**
     * Champs personnalisés filtrables : `cp[code]=valeur`, ou `cp[code][min]` et `cp[code][max]`.
     *
     * @param list<DefinitionChamp> $definitions
     *
     * @return array{0: list<string>, 1: array<string, mixed>, 2: array<string, string|array{min: string, max: string}>} conditions, paramètres, valeurs retenues
     */
    public static function champs(CibleChampsChantier $cible, array $definitions, mixed $saisie): array
    {
        $saisie = \is_array($saisie) ? $saisie : [];
        $where = [];
        $parametres = [];
        $retenues = [];
        foreach ($definitions as $i => $d) {
            $brut = $saisie[$d->code] ?? null;
            $expression = $cible->expressionFiltre($d);
            if ($d->type->filtreParIntervalle()) {
                $retenue = ['min' => '', 'max' => ''];
                foreach (['min' => '>=', 'max' => '<='] as $borne => $operateur) {
                    $texte = \is_array($brut) && \is_string($brut[$borne] ?? null) ? trim($brut[$borne]) : '';
                    $valeur = TypeChamp::Date === $d->type ? $texte : str_replace([' ', "\u{00A0}", ','], ['', '', '.'], $texte);
                    if (1 !== preg_match(TypeChamp::Date === $d->type ? '/^\d{4}-\d{2}-\d{2}$/' : '/^-?\d{1,14}(\.\d{1,4})?$/', $valeur)) {
                        continue;
                    }
                    $where[] = "{$expression} {$operateur} :cp{$i}_{$borne}";
                    $parametres["cp{$i}_{$borne}"] = $valeur;
                    $retenue[$borne] = $texte;
                }
                if (['min' => '', 'max' => ''] !== $retenue) {
                    $retenues[$d->code] = $retenue;
                }
                continue;
            }
            $valeur = \is_string($brut) ? trim($brut) : '';
            if ('' !== $valeur && mb_strlen($valeur) <= 100 && (TypeChamp::Booleen !== $d->type || \in_array($valeur, ['0', '1'], true))) {
                $where[] = "{$expression} = :cp{$i}";
                $parametres["cp{$i}"] = $valeur;
                $retenues[$d->code] = $valeur;
            }
        }

        return [$where, $parametres, $retenues];
    }
}
