<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\MiseAJour;

use Blobora\Core\MiseAJour\Secours;

/**
 * Sauvegarde de la base avant une mise à jour (docs/specifications/mises-a-jour.md §7 étape 3, §9.1).
 *
 * Fichier SQL compressé, **une instruction par ligne** (les chaînes passent par PDO::quote, qui
 * échappe les retours à la ligne) : Secours::restaurerTranche le rejoue ligne à ligne et peut
 * reprendre au milieu. Produit par tranches de quelques secondes (curseur table + rang), pour
 * tenir dans le temps d'exécution des hébergements mutualisés. Le portail est en maintenance
 * pendant la sauvegarde : les données ne bougent pas entre deux tranches.
 *
 * Toutes les tables de la base sont sauvegardées : Blobora demande une base qui lui est propre
 * (INSTALLATION.md §2).
 */
final class SauvegardeBase
{
    private const LIGNES_PAR_INSERT = 200;

    public function __construct(private readonly \PDO $pdo)
    {
    }

    /** @return list<string> */
    public function tables(): array
    {
        $tables = [];
        foreach ($this->pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(\PDO::FETCH_NUM) as $ligne) {
            $tables[] = (string) $ligne[0];
        }
        sort($tables, \SORT_STRING);

        return $tables;
    }

    /** Taille estimée de la base, en octets (données + index). */
    public function tailleEstimee(): int
    {
        return (int) $this->pdo->query('SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
    }

    /**
     * Écrit une tranche de la sauvegarde.
     *
     * @param array{tables?: list<string>, table?: int, rang?: int} $curseur vide au départ
     *
     * @return array{tables: list<string>, table: int, rang: int, fini: bool}
     */
    public function exporterTranche(string $fichier, array $curseur, float $budget = Secours::BUDGET_SECONDES): array
    {
        $debut = microtime(true);
        $tables = $curseur['tables'] ?? $this->tables();
        $indice = $curseur['table'] ?? 0;
        $rang = $curseur['rang'] ?? 0;
        $flux = gzopen($fichier, 0 === $indice && 0 === $rang ? 'wb6' : 'ab6');
        if (false === $flux) {
            throw new \RuntimeException('Impossible d\'écrire la sauvegarde '.$fichier);
        }
        try {
            if (0 === $indice && 0 === $rang) {
                gzwrite($flux, Secours::ENTETE_TABLES.implode(',', $tables)."\n");
            }
            while ($indice < \count($tables)) {
                $table = $tables[$indice];
                if (1 !== preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                    throw new \RuntimeException('Nom de table inattendu : '.$table);
                }
                if (0 === $rang) {
                    $creation = (string) $this->pdo->query('SHOW CREATE TABLE `'.$table.'`')->fetch(\PDO::FETCH_NUM)[1];
                    gzwrite($flux, 'DROP TABLE IF EXISTS `'.$table."`;\n".str_replace(["\r\n", "\n", "\r"], ' ', $creation).";\n");
                }
                $lignes = $this->pdo->query(sprintf('SELECT * FROM `%s` LIMIT %d OFFSET %d', $table, self::LIGNES_PAR_INSERT, $rang))->fetchAll(\PDO::FETCH_ASSOC);
                if ([] !== $lignes) {
                    gzwrite($flux, $this->insertion($table, $lignes)."\n");
                    $rang += \count($lignes);
                }
                if (\count($lignes) < self::LIGNES_PAR_INSERT) {
                    ++$indice;
                    $rang = 0;
                }
                if (microtime(true) - $debut > $budget) {
                    break;
                }
            }
        } finally {
            gzclose($flux);
        }
        @chmod($fichier, 0o600);

        return ['tables' => $tables, 'table' => $indice, 'rang' => $rang, 'fini' => $indice >= \count($tables)];
    }

    /** @param list<array<string, mixed>> $lignes */
    private function insertion(string $table, array $lignes): string
    {
        $colonnes = array_map(static fn (string $c): string => '`'.str_replace('`', '``', $c).'`', array_keys($lignes[0]));
        $valeurs = [];
        foreach ($lignes as $ligne) {
            $valeurs[] = '('.implode(',', array_map(fn (mixed $v): string => null === $v ? 'NULL' : (string) $this->pdo->quote((string) $v), $ligne)).')';
        }

        return 'INSERT INTO `'.$table.'` ('.implode(',', $colonnes).') VALUES '.implode(',', $valeurs).';';
    }
}
