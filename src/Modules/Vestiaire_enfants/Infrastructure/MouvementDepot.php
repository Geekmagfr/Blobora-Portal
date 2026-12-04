<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Déplacements des vêtements (`vestiaire_enfants_mouvements`), avec les foyers d'avant et d'après. */
final class MouvementDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function ajouter(int $vetementId, string $type, ?int $de, ?int $vers, ?string $commentaire, ?int $auteur, bool $demo = false): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO vestiaire_enfants_mouvements (vetement_id, type, de_id, vers_id, commentaire, le, cree_par, is_demo)
            VALUES (:vetement, :type, :de, :vers, :commentaire, UTC_TIMESTAMP(), :auteur, :demo)')
            ->execute(['vetement' => $vetementId, 'type' => $type, 'de' => $de, 'vers' => $vers, 'commentaire' => $commentaire, 'auteur' => $auteur, 'demo' => $demo ? 1 : 0]);
    }

    /** @return list<array{type: string, de_id: ?int, vers_id: ?int, commentaire: ?string, le: string}> du plus récent au plus ancien */
    public function duVetement(int $vetementId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT type, de_id, vers_id, commentaire, le FROM vestiaire_enfants_mouvements WHERE vetement_id = :id ORDER BY le DESC, id DESC');
        $requete->execute(['id' => $vetementId]);

        return array_map(static fn (array $l): array => ['type' => (string) $l['type'], 'de_id' => null !== $l['de_id'] ? (int) $l['de_id'] : null,
            'vers_id' => null !== $l['vers_id'] ? (int) $l['vers_id'] : null, 'commentaire' => null !== $l['commentaire'] ? (string) $l['commentaire'] : null, 'le' => (string) $l['le']],
            array_values(array_filter($requete->fetchAll(), 'is_array')));
    }
}
