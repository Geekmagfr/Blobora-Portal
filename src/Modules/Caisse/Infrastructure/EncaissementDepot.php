<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Caisse\Domain\Encaissement;
use PortailAsso\Modules\Caisse\Domain\Moyen;

/**
 * Table `caisse_encaissements`, en ajout seul (ADR 0030) : aucune méthode ne
 * modifie le montant, la date, la nature ou le payeur.
 */
final class EncaissementDepot
{
    public const PAR_PAGE = 50;

    private const SELECT = 'SELECT e.*, n.code AS nature_code, n.libelle AS nature_libelle, c.libelle AS caisse_libelle, '
        .'t.nom AS tiers_nom, t.prenom AS tiers_prenom, u.nom_affiche AS encaisse_par_nom, a.nom_affiche AS annule_par_nom, r.numero AS remise_numero '
        .'FROM caisse_encaissements e JOIN caisse_natures n ON n.id = e.nature_id LEFT JOIN caisse_caisses c ON c.id = e.caisse_id '
        .'LEFT JOIN tiers t ON t.id = e.tiers_id JOIN utilisateurs u ON u.id = e.encaisse_par LEFT JOIN utilisateurs a ON a.id = e.annule_par '
        .'LEFT JOIN caisse_remises r ON r.id = e.remise_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /**
     * @param array{numero: string, date: string, montant: int, nature: int, moyen: string, cheque_numero: ?string, cheque_banque: ?string, caisse: ?int,
     *              tiers: ?int, commentaire: ?string, entite_type: ?string, entite_id: ?int, auteur: int} $d
     */
    public function inserer(array $d): int
    {
        $lien = null === $d['entite_type'] ? null : $d['entite_type'].':'.$d['entite_id'];
        $this->connexion->pdo()->prepare('INSERT INTO caisse_encaissements (numero, date, montant_centimes, nature_id, moyen, cheque_numero, cheque_banque, caisse_id, tiers_id, '
            .'commentaire, entite_type, entite_id, lien_actif, encaisse_par, cree_le) VALUES (:numero, :date, :montant, :nature, :moyen, :cheque_numero, :cheque_banque, :caisse, :tiers, '
            .':commentaire, :entite_type, :entite_id, :lien, :auteur, UTC_TIMESTAMP())')->execute([
                'numero' => $d['numero'], 'date' => $d['date'], 'montant' => $d['montant'], 'nature' => $d['nature'], 'moyen' => $d['moyen'],
                'cheque_numero' => $d['cheque_numero'], 'cheque_banque' => $d['cheque_banque'], 'caisse' => $d['caisse'], 'tiers' => $d['tiers'],
                'commentaire' => $d['commentaire'], 'entite_type' => $d['entite_type'], 'entite_id' => $d['entite_id'], 'lien' => $lien, 'auteur' => $d['auteur'],
            ]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function lienActifExiste(string $entiteType, int $entiteId): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM caisse_encaissements WHERE lien_actif = :lien');
        $requete->execute(['lien' => $entiteType.':'.$entiteId]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function parId(int $id): ?Encaissement
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE e.id = :id');
        $requete->execute(['id' => $id]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydrater($l) : null;
    }

    public function parNumero(string $numero): ?Encaissement
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE e.numero = :numero');
        $requete->execute(['numero' => $numero]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydrater($l) : null;
    }

    public function actifPourEntite(string $entiteType, int $entiteId): ?Encaissement
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE e.lien_actif = :lien');
        $requete->execute(['lien' => $entiteType.':'.$entiteId]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydrater($l) : null;
    }

    /** Verrouille la ligne pour l'annulation ou la remise (SELECT … FOR UPDATE). */
    public function verrouiller(int $id): void
    {
        $this->connexion->pdo()->prepare('SELECT id FROM caisse_encaissements WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
    }

    public function annuler(int $id, string $motif, int $auteur): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE caisse_encaissements SET annule_le = UTC_TIMESTAMP(), annule_par = :auteur, motif_annulation = :motif, lien_actif = NULL '
            .'WHERE id = :id AND annule_le IS NULL AND remise_id IS NULL');
        $requete->execute(['auteur' => $auteur, 'motif' => $motif, 'id' => $id]);

        return 1 === $requete->rowCount();
    }

    /**
     * Filtres : du, au (Y-m-d), nature (id), moyen, caisse (id), auteur (id), tiers (id), etat (actifs|annules|tous), remise (remis|non_remis).
     *
     * @param array<string, scalar|null> $filtres
     *
     * @return array{0: list<Encaissement>, 1: int} page, nombre total
     */
    public function rechercher(array $filtres, int $page): array
    {
        [$where, $parametres] = self::conditions($filtres);
        $pdo = $this->connexion->pdo();
        $compte = $pdo->prepare('SELECT COUNT(*) FROM caisse_encaissements e'.$where);
        $compte->execute($parametres);
        $requete = $pdo->prepare(self::SELECT.$where.' ORDER BY e.date DESC, e.id DESC LIMIT '.self::PAR_PAGE.' OFFSET '.(max(1, $page) - 1) * self::PAR_PAGE);
        $requete->execute($parametres);

        return [array_map(self::hydrater(...), $requete->fetchAll(\PDO::FETCH_ASSOC)), (int) $compte->fetchColumn()];
    }

    /**
     * @param array<string, scalar|null> $filtres
     *
     * @return \Generator<Encaissement>
     */
    public function pourExport(array $filtres): \Generator
    {
        [$where, $parametres] = self::conditions($filtres);
        $requete = $this->connexion->pdo()->prepare(self::SELECT.$where.' ORDER BY e.date, e.id');
        $requete->execute($parametres);
        while (\is_array($l = $requete->fetch(\PDO::FETCH_ASSOC))) {
            yield self::hydrater($l);
        }
    }

    /**
     * @param array<string, scalar|null> $filtres
     *
     * @return array{nombre: int, total: int} encaissements non annulés
     */
    public function totaux(array $filtres): array
    {
        [$where, $parametres] = self::conditions(['etat' => 'actifs'] + $filtres);
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*), COALESCE(SUM(e.montant_centimes), 0) FROM caisse_encaissements e'.$where);
        $requete->execute($parametres);
        $l = $requete->fetch(\PDO::FETCH_NUM);

        return ['nombre' => (int) ($l[0] ?? 0), 'total' => (int) ($l[1] ?? 0)];
    }

    /**
     * Solde des caisses : espèces et chèques non annulés, non remis.
     *
     * @return array<int, array{especes: int, cheques: int, nombre_cheques: int}> par caisse
     */
    public function soldes(): array
    {
        $soldes = [];
        $requete = $this->connexion->pdo()->query('SELECT caisse_id, moyen, COUNT(*) AS nombre, SUM(montant_centimes) AS total FROM caisse_encaissements '
            .'WHERE caisse_id IS NOT NULL AND annule_le IS NULL AND remise_id IS NULL GROUP BY caisse_id, moyen');
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $id = (int) $l['caisse_id'];
            $soldes[$id] ??= ['especes' => 0, 'cheques' => 0, 'nombre_cheques' => 0];
            if (Moyen::Cheque->value === $l['moyen']) {
                $soldes[$id]['cheques'] = (int) $l['total'];
                $soldes[$id]['nombre_cheques'] = (int) $l['nombre'];
            } else {
                $soldes[$id]['especes'] = (int) $l['total'];
            }
        }

        return $soldes;
    }

    /** @return array<string, int> code de nature => total du mois (non annulés) */
    public function totauxParNature(\DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT n.code, SUM(e.montant_centimes) FROM caisse_encaissements e JOIN caisse_natures n ON n.id = e.nature_id '
            .'WHERE e.annule_le IS NULL AND e.date BETWEEN :du AND :au GROUP BY n.code ORDER BY MIN(n.ordre)');
        $requete->execute(['du' => $du->format('Y-m-d'), 'au' => $au->format('Y-m-d')]);
        $totaux = [];
        foreach ($requete->fetchAll(\PDO::FETCH_NUM) as $l) {
            $totaux[(string) $l[0]] = (int) $l[1];
        }

        return $totaux;
    }

    /** @return list<Encaissement> espèces et chèques d'une caisse en attente de remise */
    public function nonRemis(int $caisseId): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE e.caisse_id = :caisse AND e.annule_le IS NULL AND e.remise_id IS NULL ORDER BY e.moyen DESC, e.date, e.id');
        $requete->execute(['caisse' => $caisseId]);

        return array_map(self::hydrater(...), $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Rattache à la remise ceux des encaissements encore disponibles (verrouillés).
     *
     * @param list<int> $ids
     *
     * @return list<Encaissement> encaissements effectivement rattachés
     */
    public function rattacherARemise(array $ids, int $caisseId, int $remiseId): array
    {
        if ([] === $ids) {
            return [];
        }
        $pdo = $this->connexion->pdo();
        $marques = implode(',', array_fill(0, \count($ids), '?'));
        $pdo->prepare("SELECT id FROM caisse_encaissements WHERE id IN ({$marques}) FOR UPDATE")->execute($ids);
        $requete = $pdo->prepare("UPDATE caisse_encaissements SET remise_id = ? WHERE id IN ({$marques}) AND caisse_id = ? AND annule_le IS NULL AND remise_id IS NULL");
        $requete->execute([$remiseId, ...$ids, $caisseId]);

        return $this->deRemise($remiseId);
    }

    /** @return list<Encaissement> */
    public function deRemise(int $remiseId): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE e.remise_id = :remise ORDER BY e.moyen DESC, e.date, e.id');
        $requete->execute(['remise' => $remiseId]);

        return array_map(self::hydrater(...), $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function detacherDeRemise(int $remiseId): void
    {
        $this->connexion->pdo()->prepare('UPDATE caisse_encaissements SET remise_id = NULL WHERE remise_id = :remise')->execute(['remise' => $remiseId]);
    }

    /** @return list<array{numero: string, date: string, montant: int, nature: string, annule: bool}> encaissements payés par ce tiers */
    public function pourTiers(int $tiersId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT e.numero, e.date, e.montant_centimes, n.libelle, e.annule_le FROM caisse_encaissements e JOIN caisse_natures n ON n.id = e.nature_id '
            .'WHERE e.tiers_id = :t ORDER BY e.date DESC, e.id DESC LIMIT 100');
        $requete->execute(['t' => $tiersId]);

        return array_map(static fn (array $l): array => ['numero' => (string) $l['numero'], 'date' => (string) $l['date'], 'montant' => (int) $l['montant_centimes'],
            'nature' => (string) $l['libelle'], 'annule' => null !== $l['annule_le']], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * @param array<string, scalar|null> $filtres
     *
     * @return array{0: string, 1: array<string, scalar>}
     */
    private static function conditions(array $filtres): array
    {
        $conditions = [];
        $parametres = [];
        $date = static fn (mixed $v): ?string => \is_string($v) && 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $entier = static fn (mixed $v): int => \is_scalar($v) && 1 === preg_match('/^[1-9]\d{0,18}$/', (string) $v) ? (int) $v : 0;
        if (null !== $du = $date($filtres['du'] ?? null)) {
            $conditions[] = 'e.date >= :du';
            $parametres['du'] = $du;
        }
        if (null !== $au = $date($filtres['au'] ?? null)) {
            $conditions[] = 'e.date <= :au';
            $parametres['au'] = $au;
        }
        foreach (['nature' => 'e.nature_id', 'caisse' => 'e.caisse_id', 'auteur' => 'e.encaisse_par', 'tiers' => 'e.tiers_id'] as $cle => $colonne) {
            if (0 !== $id = $entier($filtres[$cle] ?? null)) {
                $conditions[] = "{$colonne} = :{$cle}";
                $parametres[$cle] = $id;
            }
        }
        if (null !== $moyen = Moyen::tryFrom((string) ($filtres['moyen'] ?? ''))) {
            $conditions[] = 'e.moyen = :moyen';
            $parametres['moyen'] = $moyen->value;
        }
        $etat = (string) ($filtres['etat'] ?? 'tous');
        if ('actifs' === $etat) {
            $conditions[] = 'e.annule_le IS NULL';
        } elseif ('annules' === $etat) {
            $conditions[] = 'e.annule_le IS NOT NULL';
        }
        $remise = (string) ($filtres['remise'] ?? '');
        if ('remis' === $remise) {
            $conditions[] = 'e.remise_id IS NOT NULL';
        } elseif ('non_remis' === $remise) {
            $conditions[] = 'e.remise_id IS NULL AND e.caisse_id IS NOT NULL AND e.annule_le IS NULL';
        }

        return [[] === $conditions ? '' : ' WHERE '.implode(' AND ', $conditions), $parametres];
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Encaissement
    {
        $utc = new \DateTimeZone('UTC');
        $local = new \DateTimeZone(date_default_timezone_get());
        $instant = static fn (mixed $v): ?\DateTimeImmutable => null === $v ? null : (new \DateTimeImmutable((string) $v, $utc))->setTimezone($local);
        $texte = static fn (mixed $v): ?string => null === $v ? null : (string) $v;
        $tiers = null === $l['tiers_nom'] ? null : (null === $l['tiers_prenom'] || '' === $l['tiers_prenom'] ? (string) $l['tiers_nom'] : $l['tiers_prenom'].' '.$l['tiers_nom']);
        $creeLe = $instant($l['cree_le']);
        \assert(null !== $creeLe);

        return new Encaissement(
            (int) $l['id'], (string) $l['numero'], new \DateTimeImmutable((string) $l['date']), (int) $l['montant_centimes'],
            (int) $l['nature_id'], (string) $l['nature_code'], (string) $l['nature_libelle'], Moyen::from((string) $l['moyen']),
            $texte($l['cheque_numero']), $texte($l['cheque_banque']), null === $l['caisse_id'] ? null : (int) $l['caisse_id'], $texte($l['caisse_libelle']),
            null === $l['tiers_id'] ? null : (int) $l['tiers_id'], $tiers, $texte($l['commentaire']),
            $texte($l['entite_type']), null === $l['entite_id'] ? null : (int) $l['entite_id'],
            (int) $l['encaisse_par'], (string) $l['encaisse_par_nom'], $creeLe,
            null === $l['remise_id'] ? null : (int) $l['remise_id'], $texte($l['remise_numero']),
            $instant($l['annule_le']), $texte($l['annule_par_nom']), $texte($l['motif_annulation']),
        );
    }
}
