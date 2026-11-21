<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Identite;

use PortailAsso\Core\Domain\Identite\Groupe;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;

/** Tables `groupes` et `groupes_membres` (migration core/0011). */
final class GroupeDepot
{
    private const SELECTION = 'SELECT g.id, g.nom, g.description, g.actif, g.version, '
        .'(SELECT COUNT(*) FROM groupes_membres m JOIN utilisateurs u ON u.id = m.utilisateur_id WHERE m.groupe_id = g.id AND u.actif = 1) AS nombre '
        .'FROM groupes g';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<Groupe> */
    public function tous(): array
    {
        $lignes = $this->connexion->pdo()->query(self::SELECTION.' ORDER BY g.actif DESC, g.nom')->fetchAll();

        return array_map(self::hydrater(...), array_values(array_filter($lignes, 'is_array')));
    }

    public function parId(int $id): ?Groupe
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECTION.' WHERE g.id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function nomPris(string $nom, ?int $saufId = null): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM groupes WHERE nom = :nom AND id <> :sauf');
        $requete->execute(['nom' => $nom, 'sauf' => $saufId ?? 0]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function creer(string $nom, ?string $description): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO groupes (nom, description, actif, version, cree_le, modifie_le) VALUES (:nom, :description, 1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP())')
            ->execute(['nom' => $nom, 'description' => $description]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @return bool false en cas de conflit de version */
    public function modifier(int $id, int $version, string $nom, ?string $description, bool $actif): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE groupes SET nom = :nom, description = :description, actif = :actif, version = version + 1, modifie_le = UTC_TIMESTAMP() WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'nom' => $nom, 'description' => $description, 'actif' => $actif ? 1 : 0]);

        return 1 === $requete->rowCount();
    }

    /** @return list<int> comptes membres (actifs ou non) */
    public function membres(int $groupeId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT utilisateur_id FROM groupes_membres WHERE groupe_id = :groupe ORDER BY utilisateur_id');
        $requete->execute(['groupe' => $groupeId]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * @param list<int> $ajouts
     * @param list<int> $retraits
     */
    public function changerMembres(int $groupeId, array $ajouts, array $retraits): void
    {
        $ajout = $this->connexion->pdo()->prepare('INSERT IGNORE INTO groupes_membres (groupe_id, utilisateur_id, ajoute_le) VALUES (:groupe, :utilisateur, UTC_TIMESTAMP())');
        foreach ($ajouts as $id) {
            $ajout->execute(['groupe' => $groupeId, 'utilisateur' => $id]);
        }
        $retrait = $this->connexion->pdo()->prepare('DELETE FROM groupes_membres WHERE groupe_id = :groupe AND utilisateur_id = :utilisateur');
        foreach ($retraits as $id) {
            $retrait->execute(['groupe' => $groupeId, 'utilisateur' => $id]);
        }
    }

    /** @return list<array{id: int, nom: string}> groupes actifs dont le compte est membre */
    public function groupesActifsDe(int $utilisateurId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT g.id, g.nom FROM groupes g JOIN groupes_membres m ON m.groupe_id = g.id WHERE m.utilisateur_id = :utilisateur AND g.actif = 1 ORDER BY g.nom');
        $requete->execute(['utilisateur' => $utilisateurId]);

        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'nom' => (string) $l['nom']], array_values(array_filter($requete->fetchAll(), 'is_array')));
    }

    /** @return int adhésions retirées */
    public function retirerDeTous(int $utilisateurId): int
    {
        $requete = $this->connexion->pdo()->prepare('DELETE FROM groupes_membres WHERE utilisateur_id = :utilisateur');
        $requete->execute(['utilisateur' => $utilisateurId]);

        return $requete->rowCount();
    }

    /** @param array<string, mixed> $ligne */
    private static function hydrater(array $ligne): Groupe
    {
        return new Groupe(
            id: (int) $ligne['id'],
            nom: (string) $ligne['nom'],
            description: null !== $ligne['description'] ? (string) $ligne['description'] : null,
            actif: 1 === (int) $ligne['actif'],
            version: (int) $ligne['version'],
            nombreMembres: (int) $ligne['nombre'],
        );
    }
}
