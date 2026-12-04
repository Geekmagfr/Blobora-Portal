<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\MiseAJour;

/**
 * Journal conservé lors d'un retour à la version précédente (docs/specifications/mises-a-jour.md §9.2,
 * §16.1) : les lignes de `journal` et de `mises_a_jour` écrites depuis la sauvegarde sont exportées
 * avant la restauration de la base, puis réinsérées après, avec leurs identifiants. Le journal est en
 * ajout seul : il ne perd jamais une ligne, même quand les données métier reviennent en arrière.
 *
 * Une ligne qui désigne un compte créé depuis la sauvegarde (absent de la base restaurée) est
 * réinsérée sans auteur ; l'identifiant d'origine est gardé dans son contexte.
 */
final class ReinsertionJournal
{
    /** Tables réinsérées, avec leur colonne d'auteur (clé étrangère vers `utilisateurs`). */
    public const TABLES = ['journal' => 'utilisateur_id', 'mises_a_jour' => 'lancee_par'];

    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * Repères pris au moment de la sauvegarde : dernier identifiant de chaque table.
     *
     * @return array<string, int>
     */
    public function reperes(): array
    {
        $reperes = [];
        foreach (array_keys(self::TABLES) as $table) {
            try {
                $reperes[$table] = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM `'.$table.'`')->fetchColumn();
            } catch (\PDOException) {
                $reperes[$table] = 0; // table pas encore créée : tout ce qui suivra sera réinséré
            }
        }

        return $reperes;
    }

    /**
     * Lignes écrites après les repères.
     *
     * @param array<string, int> $reperes
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function exporter(array $reperes): array
    {
        $lignes = [];
        foreach (array_keys(self::TABLES) as $table) {
            $requete = $this->pdo->prepare('SELECT * FROM `'.$table.'` WHERE id > ? ORDER BY id');
            $requete->execute([(int) ($reperes[$table] ?? 0)]);
            $lignes[$table] = array_values($requete->fetchAll(\PDO::FETCH_ASSOC));
        }

        return $lignes;
    }

    /**
     * Décompte des lignes de journal écrites depuis les repères, par type d'entité, sans les lignes
     * des mises à jour elles-mêmes : ce que le retour fera perdre (§9.2).
     *
     * @param array<string, int> $reperes
     *
     * @return array<string, int> type d'entité => nombre, du plus fréquent au moins fréquent
     */
    public function decompte(array $reperes, string $sauf): array
    {
        $requete = $this->pdo->prepare('SELECT entite_type, COUNT(*) FROM journal WHERE id > ? AND entite_type <> ? GROUP BY entite_type ORDER BY COUNT(*) DESC, entite_type');
        $requete->execute([(int) ($reperes['journal'] ?? 0), $sauf]);
        $decompte = [];
        foreach ($requete->fetchAll(\PDO::FETCH_NUM) as [$type, $nombre]) {
            $decompte[(string) $type] = (int) $nombre;
        }

        return $decompte;
    }

    /**
     * Réinsère les lignes exportées dans la base restaurée, dans la transaction de l'appelant.
     * Une ligne déjà présente (reprise après coupure) n'est pas dupliquée.
     *
     * @param array<string, list<array<string, mixed>>> $lignes
     *
     * @return int nombre de lignes réinsérées
     */
    public function reinserer(array $lignes): int
    {
        $comptes = array_flip(array_map('intval', $this->pdo->query('SELECT id FROM utilisateurs')->fetchAll(\PDO::FETCH_COLUMN)));
        $nombre = 0;
        foreach (self::TABLES as $table => $auteur) {
            $colonnes = array_flip(array_map('strval', $this->pdo->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(\PDO::FETCH_COLUMN)));
            $existe = $this->pdo->prepare('SELECT 1 FROM `'.$table.'` WHERE id = ?');
            foreach ($lignes[$table] ?? [] as $ligne) {
                $existe->execute([$ligne['id'] ?? 0]);
                if (false !== $existe->fetchColumn()) {
                    continue;
                }
                // Colonnes connues de la base restaurée seulement (la version précédente a pu en avoir moins).
                $ligne = array_intersect_key($ligne, $colonnes);
                $id = $ligne[$auteur] ?? null;
                if (null !== $id && !isset($comptes[(int) $id])) {
                    $ligne[$auteur] = null;
                    if ('journal' === $table && \array_key_exists('contexte', $ligne)) {
                        $contexte = \is_string($ligne['contexte']) ? json_decode($ligne['contexte'], true) : null;
                        $ligne['contexte'] = json_encode((\is_array($contexte) ? $contexte : []) + ['utilisateur_absent' => (int) $id], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    }
                }
                $noms = array_map(static fn (string $c): string => '`'.str_replace('`', '``', $c).'`', array_keys($ligne));
                $this->pdo->prepare('INSERT INTO `'.$table.'` ('.implode(', ', $noms).') VALUES ('.implode(', ', array_fill(0, \count($ligne), '?')).')')
                    ->execute(array_values($ligne));
                ++$nombre;
            }
        }

        return $nombre;
    }
}
