<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Maison_patrimoine\Domain\LigneEcheance;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;

/** Tables `maison_patrimoine_credits`, `maison_patrimoine_echeanciers` et `maison_patrimoine_echeances` (SPECIFICATION §9). */
final class CreditDepot
{
    private const SELECT = 'SELECT c.* FROM maison_patrimoine_credits c';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param array{libelle: string, tiers_id: ?int, capital: string, date_debut: string, assurance: string} $donnees */
    public function creer(string $code, array $donnees, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_credits (code, libelle, tiers_id, capital, date_debut, assurance, cree_par)
            VALUES (:code, :libelle, :tiers_id, :capital, :date_debut, :assurance, :auteur)')->execute(['code' => $code, 'auteur' => $auteur] + $donnees);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param array{libelle: string, tiers_id: ?int, capital: string, date_debut: string, assurance: string} $donnees
     *
     * @return bool faux si la fiche a changé entre-temps
     */
    public function modifier(int $id, int $version, array $donnees): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_credits SET libelle = :libelle, tiers_id = :tiers_id, capital = :capital, date_debut = :date_debut,
            assurance = :assurance, version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version] + $donnees);

        return 1 === $requete->rowCount();
    }

    public function definirCorbeille(int $id, bool $corbeille): void
    {
        $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_credits SET supprime_le = '.($corbeille ? 'UTC_TIMESTAMP()' : 'NULL').', version = version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    /** Suppression définitive ; échéanciers et échéances suivent (ON DELETE CASCADE). */
    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_credits WHERE id = :id AND supprime_le IS NOT NULL')->execute(['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function parCode(string $code): ?array
    {
        return $this->lire(' WHERE c.code = BINARY :code AND c.supprime_le IS NULL', ['code' => $code])[0] ?? null;
    }

    /** @return array<string, mixed>|null crédit hors corbeille, sauf demande contraire ; verrouillé si demandé */
    public function parId(int $id, bool $corbeilleComprise = false, bool $verrouiller = false): ?array
    {
        if ($verrouiller) {
            $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_credits WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
        }

        return $this->lire(' WHERE c.id = :id'.($corbeilleComprise ? '' : ' AND c.supprime_le IS NULL'), ['id' => $id])[0] ?? null;
    }

    /** @return list<array<string, mixed>> crédits hors corbeille, du plus ancien au plus récent */
    public function tous(): array
    {
        return $this->lire(' WHERE c.supprime_le IS NULL ORDER BY c.date_debut, c.libelle, c.id', []);
    }

    /** @return list<array<string, mixed>> */
    public function dansLaCorbeille(): array
    {
        return $this->lire(' WHERE c.supprime_le IS NOT NULL ORDER BY c.supprime_le DESC', []);
    }

    /**
     * @param list<LigneEcheance> $lignes
     */
    public function ajouterEcheancier(int $creditId, string $nature, string $dateEffet, bool $ecartConfirme, array $lignes, ?int $auteur): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO maison_patrimoine_echeanciers (credit_id, nature, date_effet, ecart_confirme, cree_par) VALUES (:credit, :nature, :date, :ecart, :auteur)')
            ->execute(['credit' => $creditId, 'nature' => $nature, 'date' => $dateEffet, 'ecart' => $ecartConfirme ? 1 : 0, 'auteur' => $auteur]);
        $id = (int) $pdo->lastInsertId();
        $requete = $pdo->prepare('INSERT INTO maison_patrimoine_echeances (echeancier_id, numero, date_echeance, capital, interets, assurance, restant_du)
            VALUES (:echeancier, :numero, :date, :capital, :interets, :assurance, :restant)');
        foreach ($lignes as $l) {
            $requete->execute(['echeancier' => $id, 'numero' => $l->numero, 'date' => $l->date, 'capital' => Montant::versBase($l->capital), 'interets' => Montant::versBase($l->interets),
                'assurance' => Montant::versBase($l->assurance), 'restant' => null === $l->restantDu ? null : Montant::versBase($l->restantDu)]);
        }

        return $id;
    }

    public function supprimerEcheancier(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_echeanciers WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * Échéanciers d'un crédit avec leurs échéances.
     *
     * @return list<array{id: int, nature: string, date_effet: string, ecart_confirme: bool, cree_le: string, lignes: list<LigneEcheance>}>
     */
    public function echeanciers(int $creditId): array
    {
        return $this->echeanciersDe(' WHERE e.credit_id = :credit', ['credit' => $creditId])[$creditId] ?? [];
    }

    /**
     * Échéanciers de tous les crédits hors corbeille.
     *
     * @return array<int, list<array{id: int, nature: string, date_effet: string, ecart_confirme: bool, cree_le: string, lignes: list<LigneEcheance>}>>
     */
    public function tousLesEcheanciers(): array
    {
        return $this->echeanciersDe(' JOIN maison_patrimoine_credits c ON c.id = e.credit_id WHERE c.supprime_le IS NULL', []);
    }

    /**
     * @param array<string, mixed> $parametres
     *
     * @return array<int, list<array{id: int, nature: string, date_effet: string, ecart_confirme: bool, cree_le: string, lignes: list<LigneEcheance>}>>
     */
    private function echeanciersDe(string $where, array $parametres): array
    {
        $pdo = $this->connexion->pdo();
        $requete = $pdo->prepare('SELECT e.* FROM maison_patrimoine_echeanciers e'.$where.' ORDER BY e.credit_id, e.nature, e.date_effet');
        $requete->execute($parametres);
        $echeanciers = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $e) {
            $echeanciers[(int) $e['id']] = ['credit_id' => (int) $e['credit_id'], 'id' => (int) $e['id'], 'nature' => (string) $e['nature'], 'date_effet' => (string) $e['date_effet'],
                'ecart_confirme' => 1 === (int) $e['ecart_confirme'], 'cree_le' => (string) $e['cree_le'], 'lignes' => []];
        }
        if ([] === $echeanciers) {
            return [];
        }
        $ids = array_keys($echeanciers);
        $lignes = $pdo->prepare('SELECT * FROM maison_patrimoine_echeances WHERE echeancier_id IN ('.implode(', ', array_fill(0, \count($ids), '?')).') ORDER BY echeancier_id, date_echeance');
        $lignes->execute($ids);
        foreach ($lignes->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $echeanciers[(int) $l['echeancier_id']]['lignes'][] = new LigneEcheance((string) $l['date_echeance'], (int) Montant::depuisBase($l['capital']), (int) Montant::depuisBase($l['interets']),
                (int) Montant::depuisBase($l['assurance']), null === $l['restant_du'] ? null : (int) Montant::depuisBase($l['restant_du']), null === $l['numero'] ? null : (int) $l['numero']);
        }
        $parCredit = [];
        foreach ($echeanciers as $e) {
            $credit = $e['credit_id'];
            unset($e['credit_id']);
            $parCredit[$credit][] = $e;
        }

        return $parCredit;
    }

    /**
     * @param array<string, mixed> $parametres
     *
     * @return list<array<string, mixed>>
     */
    private function lire(string $where, array $parametres): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.$where);
        $requete->execute($parametres);

        return array_values($requete->fetchAll(\PDO::FETCH_ASSOC));
    }
}
