<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Infrastructure;

/**
 * Conditions SQL des listes de jouets (SPECIFICATION §4.4) : ET entre critères
 * différents, OU entre les valeurs d'un même critère. Les jouets à la corbeille
 * n'apparaissent jamais.
 */
final class FiltresJouets
{
    /** Vues de statut : possession (en possession et prêtés, par défaut), sortis, tous. */
    public const VUES = ['possession', 'sortis', 'tous'];

    /**
     * @param array<string, mixed> $f q (texte), coffre (list<int>), vue (VUES), a_completer (bool)
     *
     * @return array{0: list<string>, 1: array<string, mixed>}
     */
    public static function conditions(array $f): array
    {
        $where = ['j.supprime_le IS NULL'];
        $parametres = [];
        $where[] = match ($f['vue'] ?? 'possession') {
            'sortis' => "j.statut_cache IN ('donne', 'vendu', 'archive')",
            'tous' => '1 = 1',
            default => "j.statut_cache IN ('en_possession', 'prete')",
        };
        $q = trim((string) ($f['q'] ?? ''));
        if ('' !== $q) {
            $where[] = '(j.nom LIKE :q1 OR j.marque LIKE :q2 OR j.modele LIKE :q3 OR j.reference LIKE :q4)';
            $motif = '%'.addcslashes($q, '%_\\').'%';
            foreach (['q1', 'q2', 'q3', 'q4'] as $cle) {
                $parametres[$cle] = $motif;
            }
        }
        self::parmi($where, $parametres, 'j.coffre_id', 'coffre', $f['coffre'] ?? []);
        if (true === ($f['a_completer'] ?? false)) {
            $where[] = 'j.a_completer = 1';
        }

        return [$where, $parametres];
    }

    /**
     * Ajoute « colonne IN (…) » pour une liste d'entiers (OU entre les valeurs).
     *
     * @param list<string> $where
     * @param array<string, mixed> $parametres
     * @param mixed $valeurs list<int>
     */
    public static function parmi(array &$where, array &$parametres, string $colonne, string $prefixe, mixed $valeurs): void
    {
        $ids = \is_array($valeurs) ? array_values(array_filter($valeurs, 'is_int')) : [];
        if ([] === $ids) {
            return;
        }
        $marques = [];
        foreach ($ids as $i => $id) {
            $marques[] = ':'.$prefixe.$i;
            $parametres[$prefixe.$i] = $id;
        }
        $where[] = $colonne.' IN ('.implode(', ', $marques).')';
    }
}
