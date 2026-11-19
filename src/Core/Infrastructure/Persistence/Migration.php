<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

/**
 * Une migration : fichier migrations/<composant>/NNNN_description.sql,
 * accompagné au besoin de NNNN_description.php retournant une fonction (\PDO): void
 * exécutée après le SQL (transformation de données).
 */
final class Migration
{
    public function __construct(
        public readonly string $composant,
        public readonly string $version,
        public readonly string $description,
        public readonly ?string $fichierSql,
        public readonly ?string $fichierPhp,
    ) {
    }

    /**
     * Découpe le SQL en instructions. Convention : une instruction se termine
     * par un point-virgule en fin de ligne ; les commentaires `--` sont ignorés.
     *
     * @return list<string>
     */
    public function instructions(): array
    {
        if (null === $this->fichierSql) {
            return [];
        }
        $contenu = (string) file_get_contents($this->fichierSql);
        $lignes = [];
        foreach (preg_split('/\R/', $contenu) ?: [] as $ligne) {
            if (1 === preg_match('/^\s*--/', $ligne)) {
                continue;
            }
            $lignes[] = $ligne;
        }
        $instructions = [];
        foreach (preg_split('/;\s*$/m', implode("\n", $lignes)) ?: [] as $morceau) {
            $morceau = trim($morceau);
            if ('' !== $morceau) {
                $instructions[] = $morceau;
            }
        }

        return $instructions;
    }

    public function libelle(): string
    {
        return sprintf('%s/%s %s', $this->composant, $this->version, $this->description);
    }
}
