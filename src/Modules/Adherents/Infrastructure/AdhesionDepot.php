<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Adherents\Domain\Adhesion;

/** Table `adherents_adhesions`. Le statut d'un tiers se déduit de la fin de sa dernière adhésion non annulée. */
final class AdhesionDepot
{
    public const PAR_PAGE = 50;

    private const SELECT = 'SELECT a.*, t.libelle AS tarif_libelle FROM adherents_adhesions a JOIN adherents_tarifs t ON t.id = a.tarif_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function inserer(int $tiersId, int $tarifId, int $montant, \DateTimeImmutable $payeLe, \DateTimeImmutable $debut, \DateTimeImmutable $fin, int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO adherents_adhesions (tiers_id, tarif_id, montant_centimes, paye_le, debut, fin, cree_par, cree_le) '
            .'VALUES (:tiers, :tarif, :montant, :paye, :debut, :fin, :auteur, UTC_TIMESTAMP())')->execute([
                'tiers' => $tiersId, 'tarif' => $tarifId, 'montant' => $montant, 'paye' => $payeLe->format('Y-m-d'),
                'debut' => $debut->format('Y-m-d'), 'fin' => $fin->format('Y-m-d'), 'auteur' => $auteur,
            ]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function noterEncaissement(int $id, string $numero): void
    {
        $this->connexion->pdo()->prepare('UPDATE adherents_adhesions SET encaissement_numero = :numero WHERE id = :id')->execute(['numero' => $numero, 'id' => $id]);
    }

    /** Verrouille les adhésions du tiers (renouvellements simultanés). */
    public function verrouillerTiers(int $tiersId): void
    {
        $this->connexion->pdo()->prepare('SELECT id FROM adherents_adhesions WHERE tiers_id = :t FOR UPDATE')->execute(['t' => $tiersId]);
    }

    public function derniereFin(int $tiersId): ?\DateTimeImmutable
    {
        $requete = $this->connexion->pdo()->prepare('SELECT MAX(fin) FROM adherents_adhesions WHERE tiers_id = :t AND annule_le IS NULL');
        $requete->execute(['t' => $tiersId]);
        $fin = $requete->fetchColumn();

        return \is_string($fin) ? new \DateTimeImmutable($fin) : null;
    }

    public function parId(int $id): ?Adhesion
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE a.id = :id');
        $requete->execute(['id' => $id]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydrater($l) : null;
    }

    /** @return list<Adhesion> annulées comprises, les plus récentes d'abord */
    public function duTiers(int $tiersId): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE a.tiers_id = :t ORDER BY a.id DESC');
        $requete->execute(['t' => $tiersId]);

        return array_map(self::hydrater(...), $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function annuler(int $id, string $motif): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE adherents_adhesions SET annule_le = UTC_TIMESTAMP(), motif_annulation = :motif WHERE id = :id AND annule_le IS NULL');
        $requete->execute(['motif' => $motif, 'id' => $id]);

        return 1 === $requete->rowCount();
    }

    /** @return list<array{id: int, paye_le: \DateTimeImmutable, debut: string, fin: string}> non annulées, dans l'ordre de création */
    public function suite(int $tiersId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id, paye_le, debut, fin FROM adherents_adhesions WHERE tiers_id = :t AND annule_le IS NULL ORDER BY id');
        $requete->execute(['t' => $tiersId]);

        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'paye_le' => new \DateTimeImmutable((string) $l['paye_le']), 'debut' => (string) $l['debut'], 'fin' => (string) $l['fin']],
            $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function redater(int $id, \DateTimeImmutable $debut, \DateTimeImmutable $fin): void
    {
        $this->connexion->pdo()->prepare('UPDATE adherents_adhesions SET debut = :debut, fin = :fin WHERE id = :id')
            ->execute(['debut' => $debut->format('Y-m-d'), 'fin' => $fin->format('Y-m-d'), 'id' => $id]);
    }

    /**
     * @param list<int> $tiersIds
     *
     * @return array<int, string> tiers => fin de la dernière adhésion non annulée (Y-m-d)
     */
    public function derniersFins(array $tiersIds): array
    {
        $ids = array_values(array_unique(array_filter($tiersIds, static fn (int $id): bool => $id > 0)));
        if ([] === $ids) {
            return [];
        }
        $marques = implode(',', array_fill(0, \count($ids), '?'));
        $requete = $this->connexion->pdo()->prepare("SELECT tiers_id, MAX(fin) FROM adherents_adhesions WHERE annule_le IS NULL AND tiers_id IN ({$marques}) GROUP BY tiers_id");
        $requete->execute($ids);
        $fins = [];
        foreach ($requete->fetchAll(\PDO::FETCH_NUM) as $l) {
            $fins[(int) $l[0]] = (string) $l[1];
        }

        return $fins;
    }

    /**
     * Adhérents (tiers ayant au moins une adhésion non annulée), avec la fin de leur dernière adhésion.
     * Filtres : statut (a_jour, expire_bientot, expiree, a_renouveler, tous), q (nom).
     *
     * @param array{statut?: string, q?: string} $filtres
     *
     * @return array{0: list<array{tiers_id: int, nom: string, fin: string, premiere: string}>, 1: int}
     */
    public function rechercher(array $filtres, \DateTimeImmutable $aujourdhui, int $joursAlerte, int $page, ?int $limite = self::PAR_PAGE): array
    {
        [$having, $parametres] = self::conditions($filtres, $aujourdhui, $joursAlerte);
        $base = 'SELECT a.tiers_id, t.nom, t.prenom, MAX(a.fin) AS fin, MIN(a.debut) AS premiere FROM adherents_adhesions a JOIN tiers t ON t.id = a.tiers_id '
            .'WHERE a.annule_le IS NULL AND t.anonymise_le IS NULL'.$having['where'].' GROUP BY a.tiers_id, t.nom, t.prenom'.$having['having'];
        $pdo = $this->connexion->pdo();
        $compte = $pdo->prepare('SELECT COUNT(*) FROM ('.$base.') x');
        $compte->execute($parametres);
        $sql = $base.' ORDER BY t.nom, t.prenom, a.tiers_id'.(null === $limite ? '' : ' LIMIT '.$limite.' OFFSET '.(max(1, $page) - 1) * $limite);
        $requete = $pdo->prepare($sql);
        $requete->execute($parametres);

        return [array_map(static fn (array $l): array => [
            'tiers_id' => (int) $l['tiers_id'],
            'nom' => null === $l['prenom'] || '' === $l['prenom'] ? (string) $l['nom'] : $l['prenom'].' '.$l['nom'],
            'fin' => (string) $l['fin'],
            'premiere' => (string) $l['premiere'],
        ], $requete->fetchAll(\PDO::FETCH_ASSOC)), (int) $compte->fetchColumn()];
    }

    /** @return array{a_jour: int, nouveaux: int} adhérents à jour aujourd'hui, et ceux dont la première adhésion a commencé ce mois-ci */
    public function compteurs(\DateTimeImmutable $aujourdhui): array
    {
        $pdo = $this->connexion->pdo();
        $aJour = $pdo->prepare('SELECT COUNT(DISTINCT tiers_id) FROM adherents_adhesions WHERE annule_le IS NULL AND debut <= :j AND fin >= :j2');
        $aJour->execute(['j' => $aujourdhui->format('Y-m-d'), 'j2' => $aujourdhui->format('Y-m-d')]);
        $nouveaux = $pdo->prepare('SELECT COUNT(*) FROM (SELECT tiers_id, MIN(debut) AS premiere FROM adherents_adhesions WHERE annule_le IS NULL GROUP BY tiers_id) x WHERE premiere >= :debut');
        $nouveaux->execute(['debut' => $aujourdhui->modify('first day of this month')->format('Y-m-d')]);

        return ['a_jour' => (int) $aJour->fetchColumn(), 'nouveaux' => (int) $nouveaux->fetchColumn()];
    }

    /**
     * @param array{statut?: string, q?: string} $filtres
     *
     * @return array{0: array{where: string, having: string}, 1: array<string, string>}
     */
    private static function conditions(array $filtres, \DateTimeImmutable $aujourdhui, int $joursAlerte): array
    {
        $where = '';
        $parametres = [];
        $q = trim($filtres['q'] ?? '');
        if ('' !== $q) {
            $where = " AND CONCAT_WS(' ', t.prenom, t.nom) LIKE :q";
            $parametres['q'] = '%'.addcslashes($q, '%_\\').'%';
        }
        $jour = $aujourdhui->format('Y-m-d');
        $alerte = $aujourdhui->modify('+'.$joursAlerte.' days')->format('Y-m-d');
        $troisMois = $aujourdhui->modify('-3 months')->format('Y-m-d');
        $having = match ($filtres['statut'] ?? 'tous') {
            'a_jour' => ' HAVING MAX(a.fin) >= :jour',
            'expire_bientot' => ' HAVING MAX(a.fin) >= :jour AND MAX(a.fin) < :alerte',
            'expiree' => ' HAVING MAX(a.fin) < :jour',
            'a_renouveler' => ' HAVING MAX(a.fin) < :alerte AND MAX(a.fin) >= :trois_mois',
            default => '',
        };
        foreach (['jour' => $jour, 'alerte' => $alerte, 'trois_mois' => $troisMois] as $nom => $valeur) {
            if (str_contains($having, ':'.$nom)) {
                $parametres[$nom] = $valeur;
            }
        }

        return [['where' => $where, 'having' => $having], $parametres];
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Adhesion
    {
        return new Adhesion((int) $l['id'], (int) $l['tiers_id'], (string) $l['tarif_libelle'], (int) $l['montant_centimes'],
            new \DateTimeImmutable((string) $l['paye_le']), new \DateTimeImmutable((string) $l['debut']), new \DateTimeImmutable((string) $l['fin']),
            null === $l['encaissement_numero'] ? null : (string) $l['encaissement_numero'],
            null === $l['annule_le'] ? null : (new \DateTimeImmutable((string) $l['annule_le'], new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(date_default_timezone_get())),
            null === $l['motif_annulation'] ? null : (string) $l['motif_annulation']);
    }
}
