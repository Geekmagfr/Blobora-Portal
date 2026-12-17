<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;

/** Tables `maison_patrimoine_frais` et `maison_patrimoine_frais_montants` (SPECIFICATION §8). */
final class FraisDepot
{
    private const SELECT = 'SELECT f.*, v.libelle AS categorie, v.ordre AS categorie_ordre FROM maison_patrimoine_frais f JOIN listes_valeurs v ON v.id = f.categorie_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param array{libelle: string, categorie_id: int, tiers_id: ?int, periodicite: string, premiere_echeance: string, fin: ?string} $donnees */
    public function creer(string $code, array $donnees, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_frais (code, libelle, categorie_id, tiers_id, periodicite, premiere_echeance, fin, cree_par)
            VALUES (:code, :libelle, :categorie_id, :tiers_id, :periodicite, :premiere_echeance, :fin, :auteur)')->execute(['code' => $code, 'auteur' => $auteur] + $donnees);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param array{libelle: string, categorie_id: int, tiers_id: ?int, periodicite: string, premiere_echeance: string, fin: ?string} $donnees
     *
     * @return bool faux si la fiche a changé entre-temps
     */
    public function modifier(int $id, int $version, array $donnees): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_frais SET libelle = :libelle, categorie_id = :categorie_id, tiers_id = :tiers_id, periodicite = :periodicite,
            premiere_echeance = :premiere_echeance, fin = :fin, version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version] + $donnees);

        return 1 === $requete->rowCount();
    }

    public function definirCorbeille(int $id, bool $corbeille): void
    {
        $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_frais SET supprime_le = '.($corbeille ? 'UTC_TIMESTAMP()' : 'NULL').', version = version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    /** Suppression définitive ; les montants suivent (ON DELETE CASCADE). */
    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_frais WHERE id = :id AND supprime_le IS NOT NULL')->execute(['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function parCode(string $code): ?array
    {
        return $this->lire(' WHERE f.code = BINARY :code AND f.supprime_le IS NULL', ['code' => $code])[0] ?? null;
    }

    /** @return array<string, mixed>|null frais hors corbeille, sauf demande contraire ; verrouillé si demandé */
    public function parId(int $id, bool $corbeilleComprise = false, bool $verrouiller = false): ?array
    {
        if ($verrouiller) {
            $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_frais WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
        }

        return $this->lire(' WHERE f.id = :id'.($corbeilleComprise ? '' : ' AND f.supprime_le IS NULL'), ['id' => $id])[0] ?? null;
    }

    /** @return list<array<string, mixed>> frais hors corbeille, par catégorie puis libellé */
    public function tous(): array
    {
        return $this->lire(' WHERE f.supprime_le IS NULL ORDER BY v.ordre, v.libelle, f.libelle, f.id', []);
    }

    /** @return list<array<string, mixed>> */
    public function dansLaCorbeille(): array
    {
        return $this->lire(' WHERE f.supprime_le IS NOT NULL ORDER BY f.supprime_le DESC', []);
    }

    public function ajouterMontant(int $fraisId, string $dateEffet, int $centimes, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_frais_montants (frais_id, date_effet, montant, cree_par) VALUES (:frais, :date, :montant, :auteur)')
            ->execute(['frais' => $fraisId, 'date' => $dateEffet, 'montant' => Montant::versBase($centimes), 'auteur' => $auteur]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function supprimerMontant(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_frais_montants WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * Montants d'un frais, par date d'effet croissante.
     *
     * @return list<array{id: int, date_effet: string, centimes: int}>
     */
    public function montants(int $fraisId): array
    {
        return $this->montantsDe(' WHERE frais_id = :frais', ['frais' => $fraisId])[$fraisId] ?? [];
    }

    /**
     * Montants de tous les frais hors corbeille.
     *
     * @return array<int, list<array{id: int, date_effet: string, centimes: int}>> par frais
     */
    public function tousLesMontants(): array
    {
        return $this->montantsDe(' WHERE frais_id IN (SELECT id FROM maison_patrimoine_frais WHERE supprime_le IS NULL)', []);
    }

    /**
     * @param array<string, int|string> $parametres
     *
     * @return array<int, list<array{id: int, date_effet: string, centimes: int}>>
     */
    private function montantsDe(string $where, array $parametres): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id, frais_id, date_effet, montant FROM maison_patrimoine_frais_montants'.$where.' ORDER BY frais_id, date_effet');
        $requete->execute($parametres);
        $montants = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $m) {
            $montants[(int) $m['frais_id']][] = ['id' => (int) $m['id'], 'date_effet' => (string) $m['date_effet'], 'centimes' => (int) Montant::depuisBase($m['montant'])];
        }

        return $montants;
    }

    /**
     * @param array<string, int|string> $parametres
     *
     * @return list<array<string, mixed>>
     */
    private function lire(string $suite, array $parametres): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.$suite);
        $requete->execute($parametres);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }
}
