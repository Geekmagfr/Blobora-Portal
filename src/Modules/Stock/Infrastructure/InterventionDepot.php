<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Stock\Domain\Intervention\Intervention;
use PortailAsso\Modules\Stock\Domain\Intervention\SaisieIntervention;
use PortailAsso\Modules\Stock\Domain\Intervention\StatutIntervention;

/** Interventions (DATABASE.md §7) et vue Atelier. */
final class InterventionDepot
{
    private const COLONNES = 'i.id, i.objet_id, i.type_id, i.description, i.priorite_id, i.statut, i.bloquante, i.demandeur_id, i.intervenant_id, i.date_prevue, '
        .'i.date_realisation, i.temps_passe_min, i.commentaire_cloture, i.etat_apres_id, i.cree_par, i.version, i.cree_le';

    /** Filtres de statut de la vue Atelier. */
    public const STATUTS = ['ouvertes', 'a_faire', 'en_cours', 'terminee', 'annulee'];

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function parId(int $id): ?Intervention
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM stock_interventions i WHERE i.id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function creer(int $objetId, SaisieIntervention $s, ?int $demandeurId, int $auteurId): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_interventions (objet_id, type_id, description, priorite_id, bloquante, demandeur_id, date_prevue, cree_par) '
            .'VALUES (:objet, :type, :description, :priorite, :bloquante, :demandeur, :date, :auteur)')
            ->execute([
                'objet' => $objetId,
                'type' => $s->typeId,
                'description' => $s->description,
                'priorite' => $s->prioriteId,
                'bloquante' => $s->bloquante ? 1 : 0,
                'demandeur' => $demandeurId,
                'date' => $s->datePrevue?->format('Y-m-d'),
                'auteur' => $auteurId,
            ]);

        return (int) $pdo->lastInsertId();
    }

    /** Correction d'une intervention ouverte. */
    public function modifier(Intervention $i, int $version, SaisieIntervention $s): bool
    {
        return $this->mettreAJour($i, $version, [
            'type_id' => $s->typeId,
            'description' => $s->description,
            'priorite_id' => $s->prioriteId,
            'bloquante' => $s->bloquante ? 1 : 0,
            'date_prevue' => $s->datePrevue?->format('Y-m-d'),
        ]);
    }

    /**
     * @param array<string, string|int|null> $champs colonnes modifiables
     */
    public function mettreAJour(Intervention $i, int $version, array $champs): bool
    {
        $autorisees = ['type_id', 'description', 'priorite_id', 'bloquante', 'date_prevue', 'statut', 'intervenant_id', 'temps_passe_min', 'commentaire_cloture', 'etat_apres_id'];
        $sets = ['version = version + 1'];
        $parametres = ['id' => $i->id, 'version' => $version];
        foreach ($champs as $colonne => $valeur) {
            if (!\in_array($colonne, $autorisees, true)) {
                throw new \InvalidArgumentException('Colonne non modifiable : '.$colonne);
            }
            $sets[] = "{$colonne} = :{$colonne}";
            $parametres[$colonne] = $valeur;
        }
        if (StatutIntervention::Terminee->value === ($champs['statut'] ?? null)) {
            $sets[] = 'date_realisation = UTC_TIMESTAMP()';
        }
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_interventions SET '.implode(', ', $sets).' WHERE id = :id AND version = :version');
        $requete->execute($parametres);

        return 1 === $requete->rowCount();
    }

    /**
     * Objets ayant une intervention bloquante ouverte (maintenance).
     *
     * @return array<int, true>
     */
    public function objetsBloques(): array
    {
        $ids = $this->connexion->pdo()->query("SELECT DISTINCT objet_id FROM stock_interventions WHERE bloquante = 1 AND statut IN ('a_faire', 'en_cours')")->fetchAll(\PDO::FETCH_COLUMN);

        return array_fill_keys(array_map('intval', $ids), true);
    }

    public function bloquanteOuverte(int $objetId): bool
    {
        return $this->compter('objet_id = :objet AND bloquante = 1 AND statut IN (\'a_faire\', \'en_cours\')', ['objet' => $objetId]) > 0;
    }

    public function nombreOuvertes(int $objetId): int
    {
        return $this->compter('objet_id = :objet AND statut IN (\'a_faire\', \'en_cours\')', ['objet' => $objetId]);
    }

    /**
     * Interventions d'un objet, ouvertes d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public function pourObjet(int $objetId): array
    {
        return $this->lignes('i.objet_id = :objet', ['objet' => $objetId], 'FIELD(i.statut, \'en_cours\', \'a_faire\', \'terminee\', \'annulee\'), i.cree_le DESC', 50);
    }

    /**
     * Vue Atelier : par priorité (ordre de la liste), puis date prévue (sans date en dernier), puis ancienneté.
     *
     * @param array{statut?: string, lieu?: int, type?: int} $filtres
     *
     * @return list<array<string, mixed>>
     */
    public function atelier(array $filtres, int $limite = 200): array
    {
        $where = [];
        $parametres = [];
        $statut = $filtres['statut'] ?? 'ouvertes';
        if ('ouvertes' === $statut || !\in_array($statut, self::STATUTS, true)) {
            $where[] = 'i.statut IN (\'a_faire\', \'en_cours\')';
        } else {
            $where[] = 'i.statut = :statut';
            $parametres['statut'] = $statut;
        }
        if (($filtres['lieu'] ?? 0) > 0) {
            $where[] = 'o.lieu_id = :lieu';
            $parametres['lieu'] = $filtres['lieu'];
        }
        if (($filtres['type'] ?? 0) > 0) {
            $where[] = 'i.type_id = :type';
            $parametres['type'] = $filtres['type'];
        }
        $ordre = \in_array($statut, ['terminee', 'annulee'], true)
            ? 'COALESCE(i.date_realisation, i.modifie_le) DESC'
            : 'p.ordre, i.date_prevue IS NULL, i.date_prevue, i.cree_le';

        return $this->lignes(implode(' AND ', $where), $parametres, $ordre, $limite);
    }

    /** @return list<array{code: string, libelle: string, couleur: ?string, nombre: int}> ouvertes par priorité */
    public function ouvertesParPriorite(): array
    {
        $requete = $this->connexion->pdo()->query('SELECT p.code, p.libelle, p.couleur, COUNT(*) AS nombre FROM stock_interventions i JOIN listes_valeurs p ON p.id = i.priorite_id '
            .'WHERE i.statut IN (\'a_faire\', \'en_cours\') GROUP BY p.id, p.code, p.libelle, p.couleur, p.ordre ORDER BY p.ordre');

        return array_map(static fn (array $l): array => ['code' => (string) $l['code'], 'libelle' => (string) $l['libelle'], 'couleur' => null === $l['couleur'] ? null : (string) $l['couleur'], 'nombre' => (int) $l['nombre']],
            $requete ? $requete->fetchAll(\PDO::FETCH_ASSOC) : []);
    }

    /**
     * Interventions demandées par un tiers (fiche tiers).
     *
     * @return list<array<string, mixed>>
     */
    public function pourDemandeur(int $tiersId): array
    {
        return $this->lignes('i.demandeur_id = :tiers', ['tiers' => $tiersId], 'i.cree_le DESC', 50);
    }

    /**
     * @param array<string, int|string> $parametres
     *
     * @return list<array<string, mixed>>
     */
    private function lignes(string $where, array $parametres, string $ordre, int $limite): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.', o.code, o.designation, o.detention, o.lieu_id, l.nom AS lieu, '
            .'p.libelle AS priorite, p.couleur AS priorite_couleur, p.ordre AS priorite_ordre, p.code AS priorite_code, t.libelle AS type, u.nom_affiche AS intervenant '
            .'FROM stock_interventions i JOIN stock_objets o ON o.id = i.objet_id JOIN stock_lieux l ON l.id = o.lieu_id '
            .'JOIN listes_valeurs p ON p.id = i.priorite_id JOIN listes_valeurs t ON t.id = i.type_id LEFT JOIN utilisateurs u ON u.id = i.intervenant_id '
            ."WHERE {$where} ORDER BY {$ordre} LIMIT ".$limite);
        $requete->execute($parametres);
        $lignes = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $lignes[] = [
                'intervention' => self::hydrater($l),
                'code' => (string) $l['code'],
                'designation' => (string) $l['designation'],
                'confie' => 'confie' === $l['detention'],
                'lieu' => (string) $l['lieu'],
                'priorite' => (string) $l['priorite'],
                'priorite_code' => (string) $l['priorite_code'],
                'priorite_couleur' => null === $l['priorite_couleur'] ? null : (string) $l['priorite_couleur'],
                'type' => (string) $l['type'],
                'intervenant' => null === $l['intervenant'] ? null : (string) $l['intervenant'],
            ];
        }

        return $lignes;
    }

    /** @param array<string, int|string> $parametres */
    private function compter(string $where, array $parametres): int
    {
        $requete = $this->connexion->pdo()->prepare("SELECT COUNT(*) FROM stock_interventions WHERE {$where}");
        $requete->execute($parametres);

        return (int) $requete->fetchColumn();
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Intervention
    {
        $utc = new \DateTimeZone('UTC');

        return new Intervention(
            (int) $l['id'],
            (int) $l['objet_id'],
            (int) $l['type_id'],
            (string) $l['description'],
            (int) $l['priorite_id'],
            StatutIntervention::from((string) $l['statut']),
            1 === (int) $l['bloquante'],
            null === $l['demandeur_id'] ? null : (int) $l['demandeur_id'],
            null === $l['intervenant_id'] ? null : (int) $l['intervenant_id'],
            null === $l['date_prevue'] ? null : new \DateTimeImmutable((string) $l['date_prevue']),
            null === $l['date_realisation'] ? null : new \DateTimeImmutable((string) $l['date_realisation'], $utc),
            null === $l['temps_passe_min'] ? null : (int) $l['temps_passe_min'],
            null === $l['commentaire_cloture'] ? null : (string) $l['commentaire_cloture'],
            null === $l['etat_apres_id'] ? null : (int) $l['etat_apres_id'],
            (int) $l['cree_par'],
            (int) $l['version'],
            new \DateTimeImmutable((string) $l['cree_le'], $utc),
        );
    }
}
