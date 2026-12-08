<?php

declare(strict_types=1);

namespace Blobora\Modules\Securite\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Accès PDO aux projets suivis par le module Sécurité. */
final class ProjetDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param list<string> $references
     * @param list<string> $typesRapports
     * @param array<string, mixed> $fraicheur
     */
    public function creer(string $slug, string $nom, string $depot, array $references, array $typesRapports, array $fraicheur): int
    {
        $requete = $this->connexion->pdo()->prepare(
            'INSERT INTO securite_projets (slug, nom, depot_canonique, references_autorisees, types_rapports, politique_fraicheur) '
            .'VALUES (:slug, :nom, :depot, :references, :types, :fraicheur)',
        );
        $requete->execute([
            'slug' => $slug,
            'nom' => $nom,
            'depot' => $depot,
            'references' => self::json($references),
            'types' => self::json($typesRapports),
            'fraicheur' => self::json($fraicheur),
        ]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function parSlug(string $slug): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM securite_projets WHERE slug = :slug');
        $requete->execute(['slug' => $slug]);
        $ligne = $requete->fetch();

        return is_array($ligne) ? $ligne : null;
    }

    public function definirActif(int $id, bool $actif, int $version): bool
    {
        $requete = $this->connexion->pdo()->prepare(
            'UPDATE securite_projets SET actif = :actif, version = version + 1 WHERE id = :id AND version = :version',
        );
        $requete->execute(['id' => $id, 'actif' => $actif ? 1 : 0, 'version' => $version]);

        return 1 === $requete->rowCount();
    }

    /** @param array<array-key, mixed> $valeur */
    private static function json(array $valeur): string
    {
        return json_encode($valeur, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
