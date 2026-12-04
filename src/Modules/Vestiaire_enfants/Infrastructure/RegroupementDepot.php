<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement;

/** Ensembles et lots (`vestiaire_enfants_regroupements`) et leur contenu. */
final class RegroupementDepot
{
    private const SELECT = 'SELECT g.*, (SELECT COUNT(*) FROM vestiaire_enfants_regroupements_vetements rv JOIN vestiaire_enfants_vetements v ON v.id = rv.vetement_id
            WHERE rv.regroupement_id = g.id AND v.supprime_le IS NULL) AS nombre FROM vestiaire_enfants_regroupements g';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array<string, mixed>> */
    public function liste(TypeRegroupement $type, ?string $statut = 'actif', bool $publicSeulement = false): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE g.type = :type'.(null === $statut ? '' : ' AND g.statut = :statut').' ORDER BY g.statut, g.nom');
        $requete->execute(['type' => $type->value] + (null === $statut ? [] : ['statut' => $statut]));

        return array_values(array_filter($requete->fetchAll(), 'is_array'));
    }

    /** @return array<string, mixed>|null */
    public function parCode(string $code, ?TypeRegroupement $type = null): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE g.code = :code'.(null === $type ? '' : ' AND g.type = :type'));
        $requete->execute(['code' => $code] + (null === $type ? [] : ['type' => $type->value]));
        $l = $requete->fetch();

        return \is_array($l) ? $l : null;
    }

    /** @return array<string, mixed>|null */
    public function parId(int $id, bool $verrouiller = false): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE g.id = :id'.($verrouiller ? ' FOR UPDATE' : ''));
        $requete->execute(['id' => $id]);
        $l = $requete->fetch();

        return \is_array($l) ? $l : null;
    }

    public function creer(TypeRegroupement $type, string $code, string $nom, ?string $description, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO vestiaire_enfants_regroupements (type, code, nom, description, cree_par) VALUES (:type, :code, :nom, :description, :auteur)')
            ->execute(['type' => $type->value, 'code' => $code, 'nom' => $nom, 'description' => $description, 'auteur' => $auteur]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function modifier(int $id, int $version, string $nom, ?string $description): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_regroupements SET nom = :nom, description = :description, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'nom' => $nom, 'description' => $description]);

        return 1 === $requete->rowCount();
    }

    public function definirStatut(int $id, bool $archive): void
    {
        $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_regroupements SET statut = :statut, archive_le = '.($archive ? 'UTC_TIMESTAMP()' : 'NULL').', version = version + 1 WHERE id = :id')
            ->execute(['id' => $id, 'statut' => $archive ? 'archive' : 'actif']);
    }

    public function toucher(int $id): void
    {
        $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_regroupements SET modifie_le = UTC_TIMESTAMP() WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return array{id: int, nom: string, code: string}|null lot contenant le vêtement */
    public function lotDuVetement(int $vetementId): ?array
    {
        $requete = $this->connexion->pdo()->prepare("SELECT g.id, g.nom, g.code FROM vestiaire_enfants_regroupements_vetements rv JOIN vestiaire_enfants_regroupements g ON g.id = rv.regroupement_id WHERE rv.vetement_id = :id AND rv.type = 'lot'");
        $requete->execute(['id' => $vetementId]);
        $l = $requete->fetch();

        return \is_array($l) ? ['id' => (int) $l['id'], 'nom' => (string) $l['nom'], 'code' => (string) $l['code']] : null;
    }

    /** @return list<array<string, mixed>> regroupements d'un vêtement */
    public function duVetement(int $vetementId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT g.* FROM vestiaire_enfants_regroupements_vetements rv JOIN vestiaire_enfants_regroupements g ON g.id = rv.regroupement_id WHERE rv.vetement_id = :id ORDER BY g.type, g.nom');
        $requete->execute(['id' => $vetementId]);

        return array_values(array_filter($requete->fetchAll(), 'is_array'));
    }

    public function ajouterVetement(int $id, TypeRegroupement $type, int $vetementId): bool
    {
        $requete = $this->connexion->pdo()->prepare('INSERT IGNORE INTO vestiaire_enfants_regroupements_vetements (regroupement_id, vetement_id, type) VALUES (:id, :vetement, :type)');
        $requete->execute(['id' => $id, 'vetement' => $vetementId, 'type' => $type->value]);

        return 1 === $requete->rowCount();
    }

    public function retirerVetement(int $id, int $vetementId): bool
    {
        $requete = $this->connexion->pdo()->prepare('DELETE FROM vestiaire_enfants_regroupements_vetements WHERE regroupement_id = :id AND vetement_id = :vetement');
        $requete->execute(['id' => $id, 'vetement' => $vetementId]);

        return 1 === $requete->rowCount();
    }
}
