<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Domain\Champ\DefinitionChamp;
use PortailAsso\Core\Domain\Champ\TypeChamp;

/**
 * Filtres sur les champs personnalisés filtrables (SPECIFICATION.md §14) :
 * `cp[code]=valeur` pour une liste ou un oui/non, `cp[code][min]` et
 * `cp[code][max]` pour un nombre, un montant ou une date. Les conditions
 * portent sur la colonne virtuelle indexée du champ (ou, à défaut, sur le JSON).
 */
final class FiltresChamps
{
    /**
     * @param list<DefinitionChamp> $definitions champs filtrables proposés
     *
     * @return array{0: list<string>, 1: array<string, int|string|float>, 2: array<string, string|array{min: string, max: string}>} conditions, paramètres, valeurs retenues
     */
    public static function construire(CibleChampsStock $cible, array $definitions, mixed $saisie, string $alias): array
    {
        $saisie = \is_array($saisie) ? $saisie : [];
        $conditions = [];
        $parametres = [];
        $retenues = [];
        foreach ($definitions as $i => $d) {
            if (!$d->filtrable || !$d->type->estFiltrable()) {
                continue;
            }
            $brut = $saisie[$d->code] ?? null;
            $expression = $cible->expressionFiltre($d, $alias);
            if ($d->type->filtreParIntervalle()) {
                $bornes = \is_array($brut) ? $brut : [];
                $retenue = ['min' => '', 'max' => ''];
                foreach (['min' => '>=', 'max' => '<='] as $borne => $operateur) {
                    $valeur = self::borne($d->type, $bornes[$borne] ?? null);
                    if (null === $valeur) {
                        continue;
                    }
                    $conditions[] = "{$expression} {$operateur} :cp{$i}_{$borne}";
                    $parametres["cp{$i}_{$borne}"] = $valeur;
                    $retenue[$borne] = \is_string($bornes[$borne]) ? trim($bornes[$borne]) : '';
                }
                if ('' !== $retenue['min'] || '' !== $retenue['max']) {
                    $retenues[$d->code] = $retenue;
                }
                continue;
            }
            $valeur = \is_string($brut) ? trim($brut) : '';
            if (TypeChamp::Booleen === $d->type && \in_array($valeur, ['0', '1'], true)) {
                $conditions[] = "{$expression} = :cp{$i}";
                $parametres["cp{$i}"] = (int) $valeur;
                $retenues[$d->code] = $valeur;
            } elseif (TypeChamp::Liste === $d->type && '' !== $valeur && mb_strlen($valeur) <= 100) {
                $conditions[] = "{$expression} = :cp{$i}";
                $parametres["cp{$i}"] = $valeur;
                $retenues[$d->code] = $valeur;
            }
        }

        return [$conditions, $parametres, $retenues];
    }

    /**
     * Valeurs retenues sous la forme de la requête (`cp[code]…`), pour les liens de pagination et d'export.
     *
     * @param array<string, string|array{min: string, max: string}> $retenues
     */
    public static function requete(array $retenues): string
    {
        return [] === $retenues ? '' : http_build_query(['cp' => array_map(static fn (string|array $v): string|array => \is_array($v) ? array_filter($v, static fn (string $b): bool => '' !== $b) : $v, $retenues)]);
    }

    private static function borne(TypeChamp $type, mixed $brut): string|float|null
    {
        if (!\is_string($brut) || '' === trim($brut)) {
            return null;
        }
        $texte = trim($brut);
        if (TypeChamp::Date === $type) {
            return 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $texte) ? $texte : null;
        }
        $texte = str_replace([' ', "\u{a0}", ','], ['', '', '.'], $texte);

        return 1 === preg_match('/^-?\d{1,14}(\.\d{1,4})?$/', $texte) ? (float) $texte : null;
    }
}
