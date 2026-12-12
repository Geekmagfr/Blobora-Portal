<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/**
 * Table `coffre_jouets_prets`. `en_cours` vaut 1 pendant le prêt et NULL après le retour :
 * l'index unique (`jouet_id`, `en_cours`) refuse un second prêt en cours, même en concurrence.
 */
final class PretDepot
{
    public const PAR_PAGE = 50;

    public const ONGLETS = ['en_cours', 'en_retard', 'rendus'];

    private const SELECT = "SELECT p.*, j.code AS jouet_code, j.nom AS jouet_nom, j.coffre_id, c.nom AS coffre_nom, c.couleur AS coffre_couleur,
            TRIM(CONCAT(COALESCE(t.prenom, ''), ' ', COALESCE(t.nom, ''))) AS emprunteur, er.libelle AS etat_retour
        FROM coffre_jouets_prets p
        JOIN coffre_jouets_jouets j ON j.id = p.jouet_id
        JOIN coffre_jouets_coffres c ON c.id = j.coffre_id
        JOIN tiers t ON t.id = p.tiers_id
        LEFT JOIN listes_valeurs er ON er.id = p.etat_retour_id";

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function creer(int $jouetId, int $tiersId, string $debut, string $retourPrevu, ?string $commentaire, ?int $auteur, bool $demo): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO coffre_jouets_prets (jouet_id, tiers_id, date_debut, retour_prevu, commentaire, en_cours, auteur_id, is_demo)
            VALUES (:jouet, :tiers, :debut, :prevu, :commentaire, 1, :auteur, :demo)')
            ->execute(['jouet' => $jouetId, 'tiers' => $tiersId, 'debut' => $debut, 'prevu' => $retourPrevu, 'commentaire' => $commentaire, 'auteur' => $auteur, 'demo' => $demo ? 1 : 0]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function parId(int $id, bool $verrouiller = false): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE p.id = :id'.($verrouiller ? ' FOR UPDATE' : ''));
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @return array<string, mixed>|null prêt en cours du jouet */
    public function enCoursDuJouet(int $jouetId): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE p.jouet_id = :id AND p.en_cours = 1');
        $requete->execute(['id' => $jouetId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @return list<array<string, mixed>> prêts du jouet, du plus récent au plus ancien */
    public function duJouet(int $jouetId): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE p.jouet_id = :id ORDER BY p.date_debut DESC, p.id DESC');
        $requete->execute(['id' => $jouetId]);

        return array_values(array_filter($requete->fetchAll(\PDO::FETCH_ASSOC), 'is_array'));
    }

    /** @return list<array<string, mixed>> */
    public function liste(string $onglet, string $aujourdhui): array
    {
        [$condition, $ordre] = match ($onglet) {
            'en_retard' => ['p.en_cours = 1 AND p.retour_prevu < :jour', 'p.retour_prevu'],
            'rendus' => ['p.en_cours IS NULL', 'p.retour_le DESC, p.id DESC'],
            default => ['p.en_cours = 1', 'p.retour_prevu'],
        };
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE j.supprime_le IS NULL AND '.$condition.' ORDER BY '.$ordre.' LIMIT '.self::PAR_PAGE);
        $requete->execute(str_contains($condition, ':jour') ? ['jour' => $aujourdhui] : []);

        return array_values(array_filter($requete->fetchAll(\PDO::FETCH_ASSOC), 'is_array'));
    }

    /** @return array<string, int> nombre par onglet */
    public function nombres(string $aujourdhui): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT SUM(p.en_cours = 1) AS en_cours, SUM(p.en_cours = 1 AND p.retour_prevu < :jour) AS en_retard, SUM(p.en_cours IS NULL) AS rendus
            FROM coffre_jouets_prets p JOIN coffre_jouets_jouets j ON j.id = p.jouet_id WHERE j.supprime_le IS NULL');
        $requete->execute(['jour' => $aujourdhui]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return ['en_cours' => (int) ($ligne['en_cours'] ?? 0), 'en_retard' => (int) ($ligne['en_retard'] ?? 0), 'rendus' => (int) ($ligne['rendus'] ?? 0)];
    }

    public function nombreEnRetard(string $aujourdhui): int
    {
        return $this->nombres($aujourdhui)['en_retard'];
    }

    public function rendre(int $id, string $date, ?int $etat, ?string $commentaire): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE coffre_jouets_prets SET en_cours = NULL, retour_le = :date, etat_retour_id = :etat,
            commentaire = COALESCE(:commentaire, commentaire), version = version + 1 WHERE id = :id AND en_cours = 1');
        $requete->execute(['id' => $id, 'date' => $date, 'etat' => $etat, 'commentaire' => $commentaire]);

        return 1 === $requete->rowCount();
    }

    public function prolonger(int $id, string $retourPrevu): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE coffre_jouets_prets SET retour_prevu = :prevu, version = version + 1 WHERE id = :id AND en_cours = 1');
        $requete->execute(['id' => $id, 'prevu' => $retourPrevu]);

        return 1 === $requete->rowCount();
    }

    /**
     * Prêts réels en retard dont le dernier rappel date d'au moins une semaine.
     *
     * @return list<array<string, mixed>>
     */
    public function aRappeler(string $aujourdhui, string $limite): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE p.en_cours = 1 AND p.retour_prevu < :jour AND p.is_demo = 0 AND j.supprime_le IS NULL
            AND (p.dernier_rappel IS NULL OR p.dernier_rappel <= :limite) ORDER BY p.auteur_id, p.retour_prevu');
        $requete->execute(['jour' => $aujourdhui, 'limite' => $limite]);

        return array_values(array_filter($requete->fetchAll(\PDO::FETCH_ASSOC), 'is_array'));
    }

    /** @param list<int> $ids */
    public function noterRappel(array $ids, string $aujourdhui): void
    {
        if ([] !== $ids) {
            $this->connexion->pdo()->prepare('UPDATE coffre_jouets_prets SET dernier_rappel = ? WHERE id IN ('.implode(', ', array_fill(0, \count($ids), '?')).')')
                ->execute([$aujourdhui, ...array_values($ids)]);
        }
    }
}
