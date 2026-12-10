<?php

declare(strict_types=1);

namespace Blobora\Modules\Securite\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Conserve aussi les relations dont la cible n'a pas été résolue. */
final class RelationDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function ajouter(int $analyseId, int $sourceId, ?int $cibleId, string $referenceCible, string $type): int
    {
        $requete = $this->connexion->pdo()->prepare(
            'INSERT INTO securite_sbom_relations (analyse_id, composant_source_id, composant_cible_id, reference_cible, type_relation) '
            .'VALUES (:analyse, :source, :cible, :reference, :type)',
        );
        $requete->execute(['analyse' => $analyseId, 'source' => $sourceId, 'cible' => $cibleId, 'reference' => $referenceCible, 'type' => $type]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }
}
