<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Stock\Domain\Regroupement\Regroupement;
use PortailAsso\Modules\Stock\Domain\Regroupement\StatutRegroupement;
use PortailAsso\Modules\Stock\Domain\Regroupement\TypeRegroupement;

/**
 * Tables `stock_regroupements` et `stock_regroupements_objets` (DATABASE.md §9).
 * Une ligne retirée reste pour l'historique ; `objet_present_id` et
 * `ensemble_objet_id` portent les deux contraintes d'unicité.
 */
final class RegroupementDepot
{
    public const PAR_PAGE = 50;

    private const COLONNES = 'r.id, r.type, r.code, r.nom, r.description, r.statut, r.version';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function parId(int $id): ?Regroupement
    {
        return $this->un('r.id = :id', ['id' => $id]);
    }

    public function parCode(string $code): ?Regroupement
    {
        return $this->un('r.code = :code', ['code' => strtoupper($code)]);
    }

    public function creer(TypeRegroupement $type, string $nom, ?string $description, int $auteurId): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_regroupements (type, nom, description, cree_par) VALUES (:type, :nom, :description, :auteur)')
            ->execute(['type' => $type->value, 'nom' => $nom, 'description' => $description, 'auteur' => $auteurId]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE stock_regroupements SET code = :code WHERE id = :id')->execute(['id' => $id, 'code' => Regroupement::codeDe($type, $id)]);

        return $id;
    }

    /** @return bool false si la version a changé entre-temps */
    public function modifier(Regroupement $r, int $version, string $nom, ?string $description): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_regroupements SET nom = :nom, description = :description, version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $r->id, 'version' => $version, 'nom' => $nom, 'description' => $description]);

        return 1 === $requete->rowCount();
    }

    /** @return bool false si la version a changé entre-temps */
    public function changerStatut(Regroupement $r, int $version, StatutRegroupement $statut): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_regroupements SET statut = :statut, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $r->id, 'version' => $version, 'statut' => $statut->value]);

        return 1 === $requete->rowCount();
    }

    /**
     * Ajoute un objet. Lève une PDOException 23000 si l'objet y est déjà ou s'il
     * appartient déjà à un autre ensemble actif.
     */
    public function ajouter(int $regroupementId, int $objetId, bool $ensemble, int $auteurId): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO stock_regroupements_objets (regroupement_id, objet_id, objet_present_id, ensemble_objet_id, ajoute_par) '
            .'VALUES (:regroupement, :objet, :present, :ensemble, :auteur)')
            ->execute(['regroupement' => $regroupementId, 'objet' => $objetId, 'present' => $objetId, 'ensemble' => $ensemble ? $objetId : null, 'auteur' => $auteurId]);
    }

    /** @return bool false si l'objet n'y était pas */
    public function retirer(int $regroupementId, int $objetId, int $auteurId): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_regroupements_objets SET retire_le = UTC_TIMESTAMP(), retire_par = :auteur, objet_present_id = NULL, ensemble_objet_id = NULL '
            .'WHERE regroupement_id = :regroupement AND objet_present_id = :objet');
        $requete->execute(['regroupement' => $regroupementId, 'objet' => $objetId, 'auteur' => $auteurId]);

        return 1 === $requete->rowCount();
    }

    /**
     * Objets présents, y compris ceux qui sont dans la corbeille (contrôles d'unicité).
     *
     * @return list<int>
     */
    public function idsPresents(int $regroupementId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT objet_id FROM stock_regroupements_objets WHERE regroupement_id = :id AND retire_le IS NULL');
        $requete->execute(['id' => $regroupementId]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Ensemble clos : ses objets peuvent rejoindre un autre ensemble. */
    public function libererEnsemble(int $regroupementId): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_regroupements_objets SET ensemble_objet_id = NULL WHERE regroupement_id = :id')->execute(['id' => $regroupementId]);
    }

    /** Ensemble rouvert : lève une PDOException 23000 si l'un de ses objets est entre-temps dans un autre ensemble actif. */
    public function reprendreEnsemble(int $regroupementId): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_regroupements_objets SET ensemble_objet_id = objet_id WHERE regroupement_id = :id AND retire_le IS NULL')->execute(['id' => $regroupementId]);
    }

    /**
     * Ensembles actifs auxquels appartiennent déjà ces objets (pour un message clair avant l'insertion).
     *
     * @param list<int> $objetIds
     *
     * @return array<int, string> objet_id => code de l'ensemble
     */
    public function ensemblesActifs(array $objetIds): array
    {
        if ([] === $objetIds) {
            return [];
        }
        $marques = implode(', ', array_fill(0, \count($objetIds), '?'));
        $requete = $this->connexion->pdo()->prepare("SELECT ro.objet_id, r.code FROM stock_regroupements_objets ro JOIN stock_regroupements r ON r.id = ro.regroupement_id WHERE ro.ensemble_objet_id IN ({$marques})");
        $requete->execute(array_values($objetIds));
        $ensembles = [];
        foreach ($requete->fetchAll(\PDO::FETCH_NUM) as [$objet, $code]) {
            $ensembles[(int) $objet] = (string) $code;
        }

        return $ensembles;
    }

    /**
     * Objets présents (hors corbeille), dans l'ordre d'ajout, avec ce qu'il faut pour la fiche et les étiquettes.
     *
     * @return list<array{id: int, code: string, designation: string, disponibilite: string, etat: string, etat_couleur: ?string, lieu: string, categorie: string, ajoute_le: string}>
     */
    public function objets(int $regroupementId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT o.id, o.code, o.designation, o.disponibilite_cache, e.libelle AS etat, e.couleur AS etat_couleur, l.nom AS lieu, c.libelle AS categorie, ro.ajoute_le '
            .'FROM stock_regroupements_objets ro JOIN stock_objets o ON o.id = ro.objet_id JOIN listes_valeurs e ON e.id = o.etat_id '
            .'JOIN stock_lieux l ON l.id = o.lieu_id JOIN stock_categories c ON c.id = o.categorie_id '
            .'WHERE ro.regroupement_id = :id AND ro.retire_le IS NULL AND o.supprime_le IS NULL ORDER BY ro.ajoute_le, ro.id');
        $requete->execute(['id' => $regroupementId]);

        return array_map(static fn (array $l): array => [
            'id' => (int) $l['id'],
            'code' => (string) $l['code'],
            'designation' => (string) $l['designation'],
            'disponibilite' => (string) $l['disponibilite_cache'],
            'etat' => (string) $l['etat'],
            'etat_couleur' => null === $l['etat_couleur'] ? null : (string) $l['etat_couleur'],
            'lieu' => (string) $l['lieu'],
            'categorie' => (string) $l['categorie'],
            'ajoute_le' => (string) $l['ajoute_le'],
        ], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Regroupements dont l'objet fait partie (fiche de l'objet).
     *
     * @return list<array{code: string, nom: string, type: string, statut: string}>
     */
    public function deLObjet(int $objetId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT r.code, r.nom, r.type, r.statut FROM stock_regroupements_objets ro JOIN stock_regroupements r ON r.id = ro.regroupement_id '
            ."WHERE ro.objet_id = :id AND ro.retire_le IS NULL AND r.supprime_le IS NULL ORDER BY r.statut = 'clos', r.type, r.id DESC");
        $requete->execute(['id' => $objetId]);

        return array_map(static fn (array $l): array => ['code' => (string) $l['code'], 'nom' => (string) $l['nom'], 'type' => (string) $l['type'], 'statut' => (string) $l['statut']], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Regroupements actifs proposés pour y ajouter un objet depuis sa fiche.
     *
     * @return list<array{id: int, code: string, nom: string, type: string}>
     */
    public function actifs(): array
    {
        $requete = $this->connexion->pdo()->query("SELECT id, code, nom, type FROM stock_regroupements WHERE statut = 'actif' AND supprime_le IS NULL ORDER BY type, nom, id");

        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'code' => (string) $l['code'], 'nom' => (string) $l['nom'], 'type' => (string) $l['type']], $requete ? $requete->fetchAll(\PDO::FETCH_ASSOC) : []);
    }

    /**
     * Liste filtrée : type, statut (actif par défaut, « tous »), recherche sur le code et le nom.
     *
     * @param array{type?: string, statut?: string, q?: string} $filtres
     *
     * @return array{0: list<array{regroupement: Regroupement, nombre: int}>, 1: int}
     */
    public function rechercher(array $filtres, int $page): array
    {
        $where = ['r.supprime_le IS NULL'];
        $parametres = [];
        if (null !== TypeRegroupement::tryFrom($filtres['type'] ?? '')) {
            $where[] = 'r.type = :type';
            $parametres['type'] = $filtres['type'];
        }
        $statut = $filtres['statut'] ?? '';
        if ('tous' !== $statut) {
            $where[] = 'r.statut = :statut';
            $parametres['statut'] = StatutRegroupement::tryFrom($statut)->value ?? StatutRegroupement::Actif->value;
        }
        $q = trim($filtres['q'] ?? '');
        if ('' !== $q) {
            $where[] = '(r.code LIKE :q OR r.nom LIKE :q2)';
            $parametres['q'] = $parametres['q2'] = '%'.addcslashes($q, '%_\\').'%';
        }
        $condition = implode(' AND ', $where);
        $pdo = $this->connexion->pdo();
        $compte = $pdo->prepare("SELECT COUNT(*) FROM stock_regroupements r WHERE {$condition}");
        $compte->execute($parametres);
        $total = (int) $compte->fetchColumn();
        $requete = $pdo->prepare('SELECT '.self::COLONNES.', (SELECT COUNT(*) FROM stock_regroupements_objets ro WHERE ro.regroupement_id = r.id AND ro.retire_le IS NULL) AS nombre '
            ."FROM stock_regroupements r WHERE {$condition} ORDER BY r.statut = 'clos', r.id DESC LIMIT ".self::PAR_PAGE.' OFFSET '.(max(1, $page) - 1) * self::PAR_PAGE);
        $requete->execute($parametres);

        return [array_map(static fn (array $l): array => ['regroupement' => self::hydrater($l), 'nombre' => (int) $l['nombre']], $requete->fetchAll(\PDO::FETCH_ASSOC)), $total];
    }

    /** @param array<string, int|string> $parametres */
    private function un(string $where, array $parametres): ?Regroupement
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES." FROM stock_regroupements r WHERE {$where} AND r.supprime_le IS NULL");
        $requete->execute($parametres);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Regroupement
    {
        return new Regroupement(
            (int) $l['id'],
            TypeRegroupement::from((string) $l['type']),
            (string) $l['code'],
            (string) $l['nom'],
            null === $l['description'] ? null : (string) $l['description'],
            StatutRegroupement::from((string) $l['statut']),
            (int) $l['version'],
        );
    }
}
