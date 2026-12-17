<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;

/**
 * Tables `maison_patrimoine_chantiers` et `maison_patrimoine_chantiers_pieces`.
 *
 * Le budget ne figure **jamais** dans les lignes renvoyées : il se lit à part
 * (budget(), budgets()), seulement pour un compte qui a `maison_patrimoine.finances`.
 */
final class ChantierDepot
{
    public const PAR_PAGE = 24;

    /** Année d'un chantier : début réel, sinon prévu, fin réelle, fin prévue, création. */
    public const ANNEE = 'YEAR(COALESCE(c.debut_reel, c.debut_prevu, c.fin_reelle, c.fin_prevue, c.cree_le))';

    public const CHAMPS = ['titre', 'type_id', 'description', 'debut_prevu', 'fin_prevue', 'debut_reel', 'fin_reelle', 'champs_perso'];

    private const SELECT = 'SELECT c.id, c.code, c.titre, c.type_id, c.description, c.etat, c.motif_abandon, c.debut_prevu, c.fin_prevue, c.debut_reel, c.fin_reelle,
            c.champs_perso, c.supprime_le, c.version, c.is_demo, c.cree_le, c.modifie_le, '.self::ANNEE.' AS annee, t.libelle AS type
        FROM maison_patrimoine_chantiers c LEFT JOIN listes_valeurs t ON t.id = c.type_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param array<string, mixed> $donnees colonnes de CHAMPS, et `budget` (centimes) */
    public function creer(string $code, array $donnees, ?int $budget, ?int $auteur): int
    {
        $colonnes = implode(', ', self::CHAMPS);
        $marques = implode(', ', array_map(static fn (string $c): string => ':'.$c, self::CHAMPS));
        $this->connexion->pdo()->prepare("INSERT INTO maison_patrimoine_chantiers (code, {$colonnes}, budget, cree_par) VALUES (:code, {$marques}, :budget, :auteur)")
            ->execute(['code' => $code, 'budget' => Montant::versBase($budget), 'auteur' => $auteur] + self::valeurs($donnees));

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return bool faux si la fiche a changé entre-temps
     */
    public function modifier(int $id, int $version, array $donnees): bool
    {
        $affectations = implode(', ', array_map(static fn (string $c): string => $c.' = :'.$c, self::CHAMPS));
        $requete = $this->connexion->pdo()->prepare("UPDATE maison_patrimoine_chantiers SET {$affectations}, version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL");
        $requete->execute(['id' => $id, 'version' => $version] + self::valeurs($donnees));

        return 1 === $requete->rowCount();
    }

    /** @return bool faux si la fiche a changé entre-temps */
    public function changerEtat(int $id, int $version, string $etat, ?string $debutReel, ?string $finReelle, ?string $motif): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_chantiers SET etat = :etat, debut_reel = :debut, fin_reelle = :fin, motif_abandon = :motif, version = version + 1
            WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version, 'etat' => $etat, 'debut' => $debutReel, 'fin' => $finReelle, 'motif' => $motif]);

        return 1 === $requete->rowCount();
    }

    public function definirCorbeille(int $id, bool $corbeille): void
    {
        $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_chantiers SET supprime_le = '.($corbeille ? 'UTC_TIMESTAMP()' : 'NULL').', version = version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    /** Suppression définitive ; jalons, lignes, photos et comparaisons suivent (ON DELETE CASCADE). */
    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_chantiers WHERE id = :id AND supprime_le IS NOT NULL')->execute(['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function parCode(string $code): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE c.code = BINARY :code AND c.supprime_le IS NULL');
        $requete->execute(['code' => $code]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @return array<string, mixed>|null chantier hors corbeille, sauf demande contraire */
    public function parId(int $id, bool $corbeilleComprise = false, bool $verrouiller = false): ?array
    {
        if ($verrouiller) {
            $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_chantiers WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
        }
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE c.id = :id'.($corbeilleComprise ? '' : ' AND c.supprime_le IS NULL'));
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /**
     * @param array{0: list<string>, 1: array<string, mixed>} $conditions voir FiltresChantiers
     *
     * @return array{elements: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function rechercher(array $conditions, int $page, int $parPage = self::PAR_PAGE): array
    {
        [$where, $parametres] = $conditions;
        $clause = ' WHERE '.implode(' AND ', ['c.supprime_le IS NULL', ...$where]);
        $compte = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM maison_patrimoine_chantiers c'.$clause);
        $compte->execute($parametres);
        $total = (int) $compte->fetchColumn();
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $requete = $this->connexion->pdo()->prepare(self::SELECT.$clause." ORDER BY FIELD(c.etat, 'en_cours', 'envisage', 'termine', 'abandonne'), c.id DESC LIMIT ".$parPage.' OFFSET '.(($page - 1) * $parPage));
        $requete->execute($parametres);

        return ['elements' => $requete->fetchAll(\PDO::FETCH_ASSOC), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * @param array{0: list<string>, 1: array<string, mixed>} $conditions
     *
     * @return list<array<string, mixed>>
     */
    public function tous(array $conditions = [[], []]): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE '.implode(' AND ', ['c.supprime_le IS NULL', ...$conditions[0]])." ORDER BY FIELD(c.etat, 'en_cours', 'envisage', 'termine', 'abandonne'), c.titre, c.id");
        $requete->execute($conditions[1]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return list<array<string, mixed>> */
    public function dansLaCorbeille(): array
    {
        return $this->connexion->pdo()->query(self::SELECT.' WHERE c.supprime_le IS NOT NULL ORDER BY c.supprime_le DESC')->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return list<int> années présentes, de la plus récente à la plus ancienne */
    public function annees(): array
    {
        return array_map('intval', $this->connexion->pdo()->query('SELECT DISTINCT '.self::ANNEE.' FROM maison_patrimoine_chantiers c WHERE c.supprime_le IS NULL ORDER BY 1 DESC')->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Budget en centimes : seulement pour un compte qui a `finances`. */
    public function budget(int $id): ?int
    {
        return $this->budgets([$id])[$id] ?? null;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, ?int>
     */
    public function budgets(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare('SELECT id, budget FROM maison_patrimoine_chantiers WHERE id IN ('.implode(', ', array_fill(0, \count($ids), '?')).')');
        $requete->execute($ids);
        $budgets = [];
        foreach ($requete->fetchAll(\PDO::FETCH_NUM) as [$id, $budget]) {
            $budgets[(int) $id] = Montant::depuisBase($budget);
        }

        return $budgets;
    }

    public function definirBudget(int $id, ?int $budget): void
    {
        $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_chantiers SET budget = :budget WHERE id = :id')->execute(['id' => $id, 'budget' => Montant::versBase($budget)]);
    }

    /** @param list<int> $pieces */
    public function definirPieces(int $id, array $pieces): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_chantiers_pieces WHERE chantier_id = :id')->execute(['id' => $id]);
        $requete = $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_chantiers_pieces (chantier_id, piece_id) VALUES (:id, :piece)');
        foreach ($pieces as $piece) {
            $requete->execute(['id' => $id, 'piece' => $piece]);
        }
    }

    /** @return list<array{id: int, nom: string, actif: bool}> pièces du chantier, archivées comprises */
    public function pieces(int $id): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT p.id, p.nom, p.actif FROM maison_patrimoine_chantiers_pieces cp JOIN maison_patrimoine_pieces p ON p.id = cp.piece_id WHERE cp.chantier_id = :id ORDER BY p.ordre, p.nom');
        $requete->execute(['id' => $id]);

        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'nom' => (string) $l['nom'], 'actif' => 1 === (int) $l['actif']], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    private static function valeurs(array $donnees): array
    {
        $valeurs = [];
        foreach (self::CHAMPS as $champ) {
            $valeurs[$champ] = $donnees[$champ] ?? null;
        }

        return $valeurs;
    }
}
