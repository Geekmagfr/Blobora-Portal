<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `coffre_jouets_coffres` : coffres des enfants et coffre « Commun ». */
final class CoffreDepot
{
    private const SELECT = "SELECT c.*, (SELECT COUNT(*) FROM coffre_jouets_jouets j WHERE j.coffre_id = c.id AND j.supprime_le IS NULL AND j.statut_cache IN ('en_possession', 'prete')) AS nb_jouets FROM coffre_jouets_coffres c";

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array<string, mixed>> coffres dans l'ordre (Commun d'abord), archivés compris si demandé */
    public function tous(bool $archivesCompris = false): array
    {
        $where = $archivesCompris ? '' : ' WHERE c.actif = 1';

        return array_map(self::ligne(...), $this->connexion->pdo()->query(self::SELECT.$where.' ORDER BY c.actif DESC, c.commun DESC, c.ordre, c.nom, c.id')->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** @return array<string, mixed>|null */
    public function parId(int $id): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE c.id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? self::ligne($ligne) : null;
    }

    public function commun(): int
    {
        return (int) $this->connexion->pdo()->query('SELECT id FROM coffre_jouets_coffres WHERE commun = 1 ORDER BY id LIMIT 1')->fetchColumn();
    }

    /** Coffre actif d'un enfant, ou null. */
    public function actifDeLEnfant(int $enfantId, int $sauf = 0): ?int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM coffre_jouets_coffres WHERE enfant_id = :enfant AND actif = 1 AND id <> :sauf LIMIT 1');
        $requete->execute(['enfant' => $enfantId, 'sauf' => $sauf]);
        $id = $requete->fetchColumn();

        return false === $id ? null : (int) $id;
    }

    /** @return list<int> coffres (actifs ou non) d'un enfant */
    public function deLEnfant(int $enfantId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM coffre_jouets_coffres WHERE enfant_id = :enfant ORDER BY id');
        $requete->execute(['enfant' => $enfantId]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function creer(string $nom, ?int $enfantId, string $couleur, int $ordre): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO coffre_jouets_coffres (nom, enfant_id, couleur, ordre) VALUES (:nom, :enfant, :couleur, :ordre)')
            ->execute(['nom' => $nom, 'enfant' => $enfantId, 'couleur' => $couleur, 'ordre' => $ordre]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @return bool faux si le coffre a changé entre-temps */
    public function modifier(int $id, int $version, string $nom, string $couleur, int $ordre, bool $actif): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE coffre_jouets_coffres SET nom = :nom, couleur = :couleur, ordre = :ordre, actif = :actif, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'nom' => $nom, 'couleur' => $couleur, 'ordre' => $ordre, 'actif' => $actif ? 1 : 0]);

        return 1 === $requete->rowCount();
    }

    /** @return list<string> couleurs des coffres actifs */
    public function couleursUtilisees(): array
    {
        return array_map('strval', $this->connexion->pdo()->query('SELECT couleur FROM coffre_jouets_coffres WHERE actif = 1')->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array<string, mixed>
     */
    private static function ligne(array $l): array
    {
        return ['id' => (int) $l['id'], 'nom' => (string) $l['nom'], 'enfant_id' => null === $l['enfant_id'] ? null : (int) $l['enfant_id'], 'commun' => 1 === (int) $l['commun'],
            'couleur' => (string) $l['couleur'], 'ordre' => (int) $l['ordre'], 'actif' => 1 === (int) $l['actif'], 'version' => (int) $l['version'],
            'demo' => 1 === (int) $l['is_demo'], 'nb_jouets' => (int) $l['nb_jouets']];
    }
}
