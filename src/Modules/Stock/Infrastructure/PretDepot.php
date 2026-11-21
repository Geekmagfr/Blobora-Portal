<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Stock\Domain\Pret\Pret;
use PortailAsso\Modules\Stock\Domain\Pret\SaisiePret;
use PortailAsso\Modules\Stock\Domain\Pret\StatutPret;

/**
 * Prêts et lignes de prêt (DATABASE.md §6). L'exclusivité « une ligne active par
 * objet » est garantie par UNIQUE(objet_actif_id) : `ajouterLigne` lève une
 * \PDOException 23000 si l'objet a déjà une ligne active, même en concurrence.
 */
final class PretDepot
{
    public const PAR_PAGE = 50;

    private const COLONNES = 'p.id, p.tiers_id, p.statut, p.date_debut, p.date_retour_prevue, p.remis_le, p.date_cloture, p.caution_montant, '
        .'p.caution_mode_id, p.caution_rendue_le, p.commentaire, p.cree_par, p.version, p.cree_le';

    /** Filtres de la liste : actifs (réservés + en cours), en retard, ou un statut. */
    public const FILTRES = ['actifs', 'en_retard', 'a_remettre', 'reserve', 'en_cours', 'clos', 'annule', 'tous'];

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function parId(int $id): ?Pret
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM stock_prets p WHERE p.id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    /** Prêt fait pour un ensemble (SPECIFICATION.md §13). */
    public function lierRegroupement(int $pretId, int $regroupementId): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_prets SET regroupement_id = :regroupement WHERE id = :id')->execute(['id' => $pretId, 'regroupement' => $regroupementId]);
    }

    /** Code de l'ensemble pour lequel le prêt a été fait, ou null. */
    public function ensembleDe(int $pretId): ?string
    {
        $requete = $this->connexion->pdo()->prepare('SELECT r.code FROM stock_prets p JOIN stock_regroupements r ON r.id = p.regroupement_id WHERE p.id = :id');
        $requete->execute(['id' => $pretId]);
        $code = $requete->fetchColumn();

        return false === $code ? null : (string) $code;
    }

    public function creer(SaisiePret $s, int $tiersId, StatutPret $statut, int $auteurId): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_prets (tiers_id, statut, date_debut, date_retour_prevue, remis_le, caution_montant, caution_mode_id, commentaire, cree_par) '
            .'VALUES (:tiers, :statut, :debut, :retour, IF(:en_cours = 1, UTC_TIMESTAMP(), NULL), :montant, :mode, :commentaire, :auteur)')
            ->execute([
                'tiers' => $tiersId,
                'statut' => $statut->value,
                'debut' => $s->dateDebut->format('Y-m-d'),
                'retour' => $s->dateRetourPrevue->format('Y-m-d'),
                'en_cours' => StatutPret::EnCours === $statut ? 1 : 0,
                'montant' => $s->cautionMontant,
                'mode' => $s->cautionModeId,
                'commentaire' => $s->commentaire,
                'auteur' => $auteurId,
            ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Ligne active pour l'objet ; l'état au départ est celui de l'objet si le prêt part tout de suite.
     *
     * @throws \PDOException 23000 si l'objet a déjà une ligne active
     */
    public function ajouterLigne(int $pretId, int $objetId, bool $depart): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO stock_prets_lignes (pret_id, objet_id, etat_depart_id, objet_actif_id) '
            .'SELECT :pret, o.id, IF(:depart = 1, o.etat_id, NULL), o.id FROM stock_objets o WHERE o.id = :objet')
            ->execute(['pret' => $pretId, 'objet' => $objetId, 'depart' => $depart ? 1 : 0]);
    }

    /**
     * Statut du prêt actif de chaque objet prêté ou réservé (maintenance).
     *
     * @return array<int, StatutPret> objet => statut
     */
    public function statutsActifs(): array
    {
        $statuts = [];
        foreach ($this->connexion->pdo()->query('SELECT l.objet_actif_id, p.statut FROM stock_prets_lignes l JOIN stock_prets p ON p.id = l.pret_id WHERE l.objet_actif_id IS NOT NULL')->fetchAll() as $l) {
            $statuts[(int) $l['objet_actif_id']] = StatutPret::from((string) $l['statut']);
        }

        return $statuts;
    }

    /** @return array{pret_id: int, statut: StatutPret, date_retour_prevue: string, tiers_id: int}|null */
    public function ligneActive(int $objetId): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT p.id, p.statut, p.date_retour_prevue, p.tiers_id FROM stock_prets_lignes l '
            .'JOIN stock_prets p ON p.id = l.pret_id WHERE l.objet_actif_id = :objet');
        $requete->execute(['objet' => $objetId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);
        if (!\is_array($ligne)) {
            return null;
        }

        return ['pret_id' => (int) $ligne['id'], 'statut' => StatutPret::from((string) $ligne['statut']), 'date_retour_prevue' => (string) $ligne['date_retour_prevue'], 'tiers_id' => (int) $ligne['tiers_id']];
    }

    /**
     * Lignes d'un prêt avec l'objet et les libellés d'état.
     *
     * @return list<array{id: int, objet_id: int, code: string, designation: string, etat_actuel_id: int, etat_depart_id: ?int, etat_depart: ?string, etat_depart_ordre: ?int,
     *     date_retour_effective: ?string, etat_retour: ?string, commentaire_retour: ?string, revenue: bool, degradee: bool, intervention_creee_id: ?int}>
     */
    public function lignes(int $pretId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT l.id, l.objet_id, o.code, o.designation, o.etat_id AS etat_actuel_id, l.etat_depart_id, d.libelle AS etat_depart, d.ordre AS etat_depart_ordre, '
            .'l.date_retour_effective, r.libelle AS etat_retour, r.ordre AS etat_retour_ordre, l.commentaire_retour, l.intervention_creee_id FROM stock_prets_lignes l JOIN stock_objets o ON o.id = l.objet_id '
            .'LEFT JOIN listes_valeurs d ON d.id = l.etat_depart_id LEFT JOIN listes_valeurs r ON r.id = l.etat_retour_id WHERE l.pret_id = :pret ORDER BY o.code');
        $requete->execute(['pret' => $pretId]);
        $lignes = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $lignes[] = [
                'id' => (int) $l['id'],
                'objet_id' => (int) $l['objet_id'],
                'code' => (string) $l['code'],
                'designation' => (string) $l['designation'],
                'etat_actuel_id' => (int) $l['etat_actuel_id'],
                'etat_depart_id' => null === $l['etat_depart_id'] ? null : (int) $l['etat_depart_id'],
                'etat_depart' => null === $l['etat_depart'] ? null : (string) $l['etat_depart'],
                'etat_depart_ordre' => null === $l['etat_depart_ordre'] ? null : (int) $l['etat_depart_ordre'],
                'date_retour_effective' => null === $l['date_retour_effective'] ? null : (string) $l['date_retour_effective'],
                'etat_retour' => null === $l['etat_retour'] ? null : (string) $l['etat_retour'],
                'commentaire_retour' => null === $l['commentaire_retour'] ? null : (string) $l['commentaire_retour'],
                'revenue' => null !== $l['date_retour_effective'],
                'degradee' => null !== $l['etat_retour_ordre'] && null !== $l['etat_depart_ordre'] && (int) $l['etat_retour_ordre'] > (int) $l['etat_depart_ordre'],
                'intervention_creee_id' => null === $l['intervention_creee_id'] ? null : (int) $l['intervention_creee_id'],
            ];
        }

        return $lignes;
    }

    /**
     * Change le statut (et les dates qui vont avec) si la version n'a pas bougé.
     *
     * @param array<string, string|int|null> $champs colonnes à modifier en plus (date_retour_prevue, date_debut, caution_rendue_le…)
     */
    public function mettreAJour(Pret $pret, int $version, array $champs): bool
    {
        $autorisees = ['statut', 'date_debut', 'date_retour_prevue', 'caution_rendue_le'];
        $sets = ['version = version + 1'];
        $parametres = ['id' => $pret->id, 'version' => $version];
        foreach ($champs as $colonne => $valeur) {
            if (!\in_array($colonne, $autorisees, true)) {
                throw new \InvalidArgumentException('Colonne non modifiable : '.$colonne);
            }
            $sets[] = "{$colonne} = :{$colonne}";
            $parametres[$colonne] = $valeur;
        }
        if (StatutPret::EnCours->value === ($champs['statut'] ?? null)) {
            $sets[] = 'remis_le = UTC_TIMESTAMP()';
        }
        if (\in_array($champs['statut'] ?? null, [StatutPret::Clos->value, StatutPret::Annule->value], true)) {
            $sets[] = 'date_cloture = UTC_TIMESTAMP()';
        }
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_prets SET '.implode(', ', $sets).' WHERE id = :id AND version = :version');
        $requete->execute($parametres);

        return 1 === $requete->rowCount();
    }

    /** Remise d'une réservation : l'état au départ de chaque ligne est l'état actuel de l'objet. */
    public function noterEtatsDepart(int $pretId): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_prets_lignes l JOIN stock_objets o ON o.id = l.objet_id SET l.etat_depart_id = o.etat_id WHERE l.pret_id = :pret')
            ->execute(['pret' => $pretId]);
    }

    /** Retour d'une ligne : elle cesse d'être active (l'objet redevient prêtable). */
    public function retournerLigne(int $ligneId, \DateTimeImmutable $date, int $etatRetourId, ?string $commentaire): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_prets_lignes SET date_retour_effective = :date, etat_retour_id = :etat, commentaire_retour = :commentaire, objet_actif_id = NULL '
            .'WHERE id = :id AND date_retour_effective IS NULL');
        $requete->execute(['id' => $ligneId, 'date' => $date->format('Y-m-d'), 'etat' => $etatRetourId, 'commentaire' => $commentaire]);

        return 1 === $requete->rowCount();
    }

    /** Retour dégradé : l'intervention créée depuis la fiche du prêt (une seule par ligne). */
    public function lierIntervention(int $ligneId, int $objetId, int $interventionId): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_prets_lignes SET intervention_creee_id = :intervention WHERE id = :id AND objet_id = :objet '
            .'AND date_retour_effective IS NOT NULL AND intervention_creee_id IS NULL');
        $requete->execute(['id' => $ligneId, 'objet' => $objetId, 'intervention' => $interventionId]);

        return 1 === $requete->rowCount();
    }

    /** @return array{id: int, pret_id: int, objet_id: int, commentaire_retour: ?string, intervention_creee_id: ?int}|null */
    public function ligne(int $ligneId): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id, pret_id, objet_id, commentaire_retour, intervention_creee_id FROM stock_prets_lignes WHERE id = :id');
        $requete->execute(['id' => $ligneId]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? ['id' => (int) $l['id'], 'pret_id' => (int) $l['pret_id'], 'objet_id' => (int) $l['objet_id'],
            'commentaire_retour' => null === $l['commentaire_retour'] ? null : (string) $l['commentaire_retour'],
            'intervention_creee_id' => null === $l['intervention_creee_id'] ? null : (int) $l['intervention_creee_id']] : null;
    }

    /** Annulation d'une réservation : toutes ses lignes sont libérées. */
    public function libererLignes(int $pretId): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_prets_lignes SET objet_actif_id = NULL WHERE pret_id = :pret')->execute(['pret' => $pretId]);
    }

    /**
     * Liste filtrée : emprunteur (nom affiché), nombre d'objets et de retours.
     *
     * @param array{filtre?: string, q?: string} $filtres
     *
     * @return array{0: list<array<string, mixed>>, 1: int} lignes de la page, total
     */
    public function rechercher(array $filtres, int $page, \DateTimeImmutable $aujourdhui): array
    {
        [$where, $parametres] = $this->conditions($filtres, $aujourdhui);
        $pdo = $this->connexion->pdo();
        $compte = $pdo->prepare("SELECT COUNT(*) FROM stock_prets p JOIN tiers t ON t.id = p.tiers_id WHERE {$where}");
        $compte->execute($parametres);
        $total = (int) $compte->fetchColumn();
        $requete = $pdo->prepare('SELECT '.self::COLONNES.", TRIM(CONCAT(COALESCE(t.prenom, ''), ' ', t.nom)) AS emprunteur, "
            .'(SELECT COUNT(*) FROM stock_prets_lignes l WHERE l.pret_id = p.id) AS nb_objets, '
            .'(SELECT GROUP_CONCAT(o.code ORDER BY o.code SEPARATOR \', \') FROM stock_prets_lignes l JOIN stock_objets o ON o.id = l.objet_id WHERE l.pret_id = p.id) AS codes '
            ."FROM stock_prets p JOIN tiers t ON t.id = p.tiers_id WHERE {$where} "
            .'ORDER BY FIELD(p.statut, \'en_cours\', \'reserve\', \'clos\', \'annule\'), p.date_retour_prevue, p.id DESC LIMIT '.self::PAR_PAGE.' OFFSET '.(max(1, $page) - 1) * self::PAR_PAGE);
        $requete->execute($parametres);
        $lignes = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $lignes[] = ['pret' => self::hydrater($l), 'emprunteur' => (string) $l['emprunteur'], 'nb_objets' => (int) $l['nb_objets'], 'codes' => (string) $l['codes']];
        }

        return [$lignes, $total];
    }

    /**
     * Prêts d'un tiers (fiche tiers), du plus récent au plus ancien.
     *
     * @return list<array{pret: Pret, codes: string}>
     */
    public function pourTiers(int $tiersId, int $limite = 50): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.', (SELECT GROUP_CONCAT(o.code ORDER BY o.code SEPARATOR \', \') FROM stock_prets_lignes l '
            .'JOIN stock_objets o ON o.id = l.objet_id WHERE l.pret_id = p.id) AS codes FROM stock_prets p WHERE p.tiers_id = :tiers ORDER BY p.date_debut DESC, p.id DESC LIMIT '.$limite);
        $requete->execute(['tiers' => $tiersId]);

        return array_map(static fn (array $l): array => ['pret' => self::hydrater($l), 'codes' => (string) $l['codes']], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** @return array{en_cours: int, en_retard: int, reserve: int, a_remettre: int} */
    public function compteurs(\DateTimeImmutable $aujourdhui): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT SUM(statut = \'en_cours\'), SUM(statut = \'en_cours\' AND date_retour_prevue < :jour), '
            .'SUM(statut = \'reserve\'), SUM(statut = \'reserve\' AND date_debut <= :jour2) FROM stock_prets WHERE statut IN (\'reserve\', \'en_cours\')');
        $jour = $aujourdhui->format('Y-m-d');
        $requete->execute(['jour' => $jour, 'jour2' => $jour]);
        $l = $requete->fetch(\PDO::FETCH_NUM) ?: [];

        return ['en_cours' => (int) ($l[0] ?? 0), 'en_retard' => (int) ($l[1] ?? 0), 'reserve' => (int) ($l[2] ?? 0), 'a_remettre' => (int) ($l[3] ?? 0)];
    }

    /**
     * @param array{filtre?: string, q?: string} $filtres
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function conditions(array $filtres, \DateTimeImmutable $aujourdhui): array
    {
        $where = ['1 = 1'];
        $parametres = [];
        $jour = $aujourdhui->format('Y-m-d');
        switch ($filtres['filtre'] ?? 'actifs') {
            case 'tous':
                break;
            case 'en_retard':
                $where[] = 'p.statut = \'en_cours\' AND p.date_retour_prevue < :jour';
                $parametres['jour'] = $jour;
                break;
            case 'a_remettre':
                $where[] = 'p.statut = \'reserve\' AND p.date_debut <= :jour';
                $parametres['jour'] = $jour;
                break;
            case 'reserve':
            case 'en_cours':
            case 'clos':
            case 'annule':
                $where[] = 'p.statut = :statut';
                $parametres['statut'] = (string) $filtres['filtre'];
                break;
            default:
                $where[] = 'p.statut IN (\'reserve\', \'en_cours\')';
        }
        $q = trim($filtres['q'] ?? '');
        if ('' !== $q) {
            $motif = '%'.addcslashes($q, '%_\\').'%';
            $where[] = '(t.nom LIKE :q1 OR t.prenom LIKE :q2 OR CONCAT(\'P-\', p.id) = :q3 OR EXISTS (SELECT 1 FROM stock_prets_lignes l JOIN stock_objets o ON o.id = l.objet_id '
                .'WHERE l.pret_id = p.id AND (o.code LIKE :q4 OR o.designation LIKE :q5)))';
            $parametres += ['q1' => $motif, 'q2' => $motif, 'q3' => mb_strtoupper($q), 'q4' => $motif, 'q5' => $motif];
        }

        return [implode(' AND ', $where), $parametres];
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Pret
    {
        $utc = new \DateTimeZone('UTC');

        return new Pret(
            (int) $l['id'],
            (int) $l['tiers_id'],
            StatutPret::from((string) $l['statut']),
            new \DateTimeImmutable((string) $l['date_debut']),
            new \DateTimeImmutable((string) $l['date_retour_prevue']),
            null === $l['remis_le'] ? null : new \DateTimeImmutable((string) $l['remis_le'], $utc),
            null === $l['date_cloture'] ? null : new \DateTimeImmutable((string) $l['date_cloture'], $utc),
            null === $l['caution_montant'] ? null : (string) $l['caution_montant'],
            null === $l['caution_mode_id'] ? null : (int) $l['caution_mode_id'],
            null === $l['caution_rendue_le'] ? null : new \DateTimeImmutable((string) $l['caution_rendue_le']),
            null === $l['commentaire'] ? null : (string) $l['commentaire'],
            (int) $l['cree_par'],
            (int) $l['version'],
            new \DateTimeImmutable((string) $l['cree_le'], $utc),
        );
    }
}
