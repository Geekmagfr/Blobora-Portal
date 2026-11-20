<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Stock\Domain\Lieu;

/** Table `stock_lieux`. */
final class LieuDepot
{
    private const COLONNES = 'id, nom, type_id, adresse, tiers_id, commentaire, actif, version';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<Lieu> actifs d'abord, puis par nom */
    public function tous(): array
    {
        $lignes = $this->connexion->pdo()->query('SELECT '.self::COLONNES.' FROM stock_lieux ORDER BY actif DESC, nom')->fetchAll();

        return array_map(self::hydrater(...), array_filter($lignes, 'is_array'));
    }

    public function parId(int $id): ?Lieu
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM stock_lieux WHERE id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function nomExiste(string $nom, int $saufId = 0): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM stock_lieux WHERE nom = :nom AND id <> :sauf');
        $requete->execute(['nom' => $nom, 'sauf' => $saufId]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function creer(string $nom, int $typeId, ?string $adresse, ?string $commentaire, ?int $tiersId = null): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_lieux (nom, type_id, adresse, commentaire, tiers_id) VALUES (:nom, :type, :adresse, :commentaire, :tiers)')
            ->execute(['nom' => $nom, 'type' => $typeId, 'adresse' => $adresse, 'commentaire' => $commentaire, 'tiers' => $tiersId]);

        return (int) $pdo->lastInsertId();
    }

    public function modifier(int $id, int $version, string $nom, int $typeId, ?string $adresse, ?string $commentaire, ?int $tiersId = null): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_lieux SET nom = :nom, type_id = :type, adresse = :adresse, commentaire = :commentaire, tiers_id = :tiers, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'nom' => $nom, 'type' => $typeId, 'adresse' => $adresse, 'commentaire' => $commentaire, 'tiers' => $tiersId]);

        return 1 === $requete->rowCount();
    }

    public function definirActif(int $id, bool $actif): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_lieux SET actif = :actif, version = version + 1 WHERE id = :id')->execute(['id' => $id, 'actif' => $actif ? 1 : 0]);
    }

    /** Objets rangés ou passés par ce lieu, articles qui s'y trouvent (phases 6 et 12). */
    public function utilisations(int $id): int
    {
        $total = 0;
        $references = [
            ['stock_objets', 'lieu_id = :id'],
            ['stock_mouvements_objets', '(lieu_avant_id = :id OR lieu_apres_id = :id2)'],
            ['stock_articles_quantites', 'lieu_id = :id'],
        ];
        foreach ($references as [$table, $condition]) {
            if ($this->connexion->tableExiste($table)) {
                $requete = $this->connexion->pdo()->prepare("SELECT COUNT(*) FROM {$table} WHERE {$condition}");
                $requete->execute(str_contains($condition, ':id2') ? ['id' => $id, 'id2' => $id] : ['id' => $id]);
                $total += (int) $requete->fetchColumn();
            }
        }

        return $total;
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM stock_lieux WHERE id = :id')->execute(['id' => $id]);
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Lieu
    {
        return new Lieu(
            (int) $l['id'],
            (string) $l['nom'],
            (int) $l['type_id'],
            null === $l['adresse'] ? null : (string) $l['adresse'],
            null === $l['tiers_id'] ? null : (int) $l['tiers_id'],
            null === $l['commentaire'] ? null : (string) $l['commentaire'],
            (bool) $l['actif'],
            (int) $l['version'],
        );
    }
}
