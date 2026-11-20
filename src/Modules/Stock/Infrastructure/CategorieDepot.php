<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Stock\Domain\Categorie;

/** Table `stock_categories`. */
final class CategorieDepot
{
    private const COLONNES = 'id, famille_id, code, libelle, ordre, actif, version';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<Categorie> */
    public function deLaFamille(int $familleId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM stock_categories WHERE famille_id = :famille ORDER BY ordre, id');
        $requete->execute(['famille' => $familleId]);

        return array_map(self::hydrater(...), array_filter($requete->fetchAll(), 'is_array'));
    }

    /** @return array<int, int> famille_id => nombre de catégories actives */
    public function nombresActives(): array
    {
        $lignes = $this->connexion->pdo()->query('SELECT famille_id, COUNT(*) FROM stock_categories WHERE actif = 1 GROUP BY famille_id')->fetchAll(\PDO::FETCH_KEY_PAIR);

        return array_map('intval', $lignes);
    }

    public function parId(int $id): ?Categorie
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM stock_categories WHERE id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function codeExiste(int $familleId, string $code): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM stock_categories WHERE famille_id = :famille AND code = :code');
        $requete->execute(['famille' => $familleId, 'code' => $code]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function libelleExiste(int $familleId, string $libelle, int $saufId = 0): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM stock_categories WHERE famille_id = :famille AND libelle = :libelle AND id <> :sauf');
        $requete->execute(['famille' => $familleId, 'libelle' => $libelle, 'sauf' => $saufId]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function creer(int $familleId, string $code, string $libelle): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_categories (famille_id, code, libelle, ordre) SELECT :famille, :code, :libelle, COALESCE(MAX(ordre), 0) + 10 FROM stock_categories WHERE famille_id = :famille2')
            ->execute(['famille' => $familleId, 'famille2' => $familleId, 'code' => $code, 'libelle' => $libelle]);

        return (int) $pdo->lastInsertId();
    }

    public function modifier(int $id, int $version, string $libelle): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_categories SET libelle = :libelle, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'libelle' => $libelle]);

        return 1 === $requete->rowCount();
    }

    public function definirActif(int $id, bool $actif): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_categories SET actif = :actif, version = version + 1 WHERE id = :id')->execute(['id' => $id, 'actif' => $actif ? 1 : 0]);
    }

    /** @param list<int> $ids */
    public function reordonner(array $ids): void
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_categories SET ordre = :ordre WHERE id = :id');
        foreach (array_values($ids) as $rang => $id) {
            $requete->execute(['ordre' => ($rang + 1) * 10, 'id' => $id]);
        }
    }

    /** Objets de cette catégorie (la table des objets arrive en phase 6). */
    public function utilisations(int $id): int
    {
        if (!$this->connexion->tableExiste('stock_objets')) {
            return 0;
        }
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM stock_objets WHERE categorie_id = :id');
        $requete->execute(['id' => $id]);

        return (int) $requete->fetchColumn();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM stock_categories WHERE id = :id')->execute(['id' => $id]);
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Categorie
    {
        return new Categorie((int) $l['id'], (int) $l['famille_id'], (string) $l['code'], (string) $l['libelle'], (int) $l['ordre'], (bool) $l['actif'], (int) $l['version']);
    }
}
