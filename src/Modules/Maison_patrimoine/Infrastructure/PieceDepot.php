<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `maison_patrimoine_pieces`. */
final class PieceDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array{id: int, nom: string, niveau: string, ordre: int, actif: bool, version: int, utilisations: int}> */
    public function toutes(bool $archivees = false): array
    {
        return array_map(self::hydrater(...), $this->connexion->pdo()->query(self::SELECT.($archivees ? '' : ' WHERE p.actif = 1').' ORDER BY p.actif DESC, p.ordre, p.nom, p.id')->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** @return array{id: int, nom: string, niveau: string, ordre: int, actif: bool, version: int, utilisations: int}|null */
    public function parId(int $id): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE p.id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function verrouiller(int $id): void
    {
        $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_pieces WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
    }

    public function creer(string $nom, string $niveau, int $ordre, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_pieces (nom, niveau, ordre, cree_par) VALUES (:nom, :niveau, :ordre, :auteur)')
            ->execute(['nom' => $nom, 'niveau' => $niveau, 'ordre' => $ordre, 'auteur' => $auteur]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function prochainOrdre(): int
    {
        return (int) $this->connexion->pdo()->query('SELECT COALESCE(MAX(ordre), 0) + 10 FROM maison_patrimoine_pieces')->fetchColumn();
    }

    /** @return bool faux si la pièce a changé entre-temps */
    public function modifier(int $id, int $version, string $nom, string $niveau, int $ordre, bool $actif): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_pieces SET nom = :nom, niveau = :niveau, ordre = :ordre, actif = :actif, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'nom' => $nom, 'niveau' => $niveau, 'ordre' => $ordre, 'actif' => $actif ? 1 : 0]);

        return 1 === $requete->rowCount();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_pieces WHERE id = :id')->execute(['id' => $id]);
    }

    /** Utilisations : chantiers et équipements (corbeille comprise), photos. */
    private const SELECT = 'SELECT p.*, (SELECT COUNT(*) FROM maison_patrimoine_chantiers_pieces cp WHERE cp.piece_id = p.id)
        + (SELECT COUNT(*) FROM maison_patrimoine_photos ph WHERE ph.piece_id = p.id)
        + (SELECT COUNT(*) FROM maison_patrimoine_equipements eq WHERE eq.piece_id = p.id)
        + (SELECT COUNT(*) FROM maison_patrimoine_sinistres_pieces sp WHERE sp.piece_id = p.id) AS utilisations FROM maison_patrimoine_pieces p';

    /**
     * @param array<string, mixed> $l
     *
     * @return array{id: int, nom: string, niveau: string, ordre: int, actif: bool, version: int, utilisations: int}
     */
    private static function hydrater(array $l): array
    {
        return ['id' => (int) $l['id'], 'nom' => (string) $l['nom'], 'niveau' => (string) $l['niveau'], 'ordre' => (int) $l['ordre'],
            'actif' => 1 === (int) $l['actif'], 'version' => (int) $l['version'], 'utilisations' => (int) $l['utilisations']];
    }
}
