<?php

declare(strict_types=1);

namespace Blobora\Modules\Securite\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Enregistre les observations de composants sans les fusionner entre analyses. */
final class ComposantDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param array<string, mixed> $composant */
    public function ajouter(int $analyseId, array $composant): int
    {
        $requete = $this->connexion->pdo()->prepare(
            'INSERT INTO securite_sbom_composants (analyse_id, bom_ref, purl, nom, groupe, version_composant, type_composant, editeur, auteur, description, portee, nature_dependance, licences, empreintes, references_externes, provenance) '
            .'VALUES (:analyse, :ref, :purl, :nom, :groupe, :version, :type, :editeur, :auteur, :description, :portee, :nature, :licences, :empreintes, :references, :provenance)',
        );
        $requete->execute([
            'analyse' => $analyseId,
            'ref' => $composant['bom_ref'],
            'purl' => $composant['purl'] ?? null,
            'nom' => $composant['nom'],
            'groupe' => $composant['groupe'] ?? null,
            'version' => $composant['version'] ?? null,
            'type' => $composant['type'],
            'editeur' => $composant['editeur'] ?? null,
            'auteur' => $composant['auteur'] ?? null,
            'description' => $composant['description'] ?? null,
            'portee' => $composant['portee'] ?? 'unknown',
            'nature' => $composant['nature_dependance'] ?? 'unknown',
            'licences' => self::json($composant['licences'] ?? []),
            'empreintes' => self::json($composant['empreintes'] ?? []),
            'references' => self::json($composant['references_externes'] ?? []),
            'provenance' => self::json($composant['provenance'] ?? []),
        ]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @return list<array<string, mixed>> */
    public function parAnalyse(int $analyseId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM securite_sbom_composants WHERE analyse_id = :analyse ORDER BY id');
        $requete->execute(['analyse' => $analyseId]);

        return $requete->fetchAll();
    }

    /** @param array<mixed> $valeur */
    private static function json(array $valeur): string
    {
        return json_encode($valeur, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
