<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/**
 * Tables `coffre_jouets_jouets` et `coffre_jouets_proches`. Les libellés des listes de
 * valeurs et le nom des proches viennent des tables du noyau (`listes_valeurs`, `tiers`).
 */
final class JouetDepot
{
    public const PAR_PAGE = 24;

    public const SELECT = 'SELECT j.*, c.nom AS coffre_nom, c.couleur AS coffre_couleur, c.enfant_id AS coffre_enfant_id, ci.nom AS coffre_initial_nom,
            cat.libelle AS categorie, et.libelle AS etat, oc.libelle AS occasion, oc.code AS occasion_code, mo.libelle AS sortie_motif,
            (SELECT p.id FROM coffre_jouets_prets p WHERE p.jouet_id = j.id AND p.en_cours = 1 LIMIT 1) AS pret_id,
            (SELECT COUNT(*) FROM coffre_jouets_proches x WHERE x.jouet_id = j.id) AS nb_proches
        FROM coffre_jouets_jouets j
        JOIN coffre_jouets_coffres c ON c.id = j.coffre_id
        JOIN coffre_jouets_coffres ci ON ci.id = j.coffre_initial_id
        LEFT JOIN listes_valeurs cat ON cat.id = j.categorie_id
        LEFT JOIN listes_valeurs et ON et.id = j.etat_id
        LEFT JOIN listes_valeurs oc ON oc.id = j.occasion_id
        LEFT JOIN listes_valeurs mo ON mo.id = j.sortie_motif_id';

    /** Colonnes de la fiche enregistrées par le formulaire. */
    public const CHAMPS = ['nom', 'coffre_id', 'marque', 'modele', 'reference', 'annee', 'categorie_id', 'etat_id', 'mode_acquisition', 'achat_direct', 'occasion_id',
        'obtention_date', 'obtention_precision', 'prix_acquisition', 'prix_indicatif', 'valeur_actuelle', 'notice_url', 'notes', 'parts_saisies'];

    /** Tris de la vue Liste : clé => expression SQL. */
    public const TRIS = ['nom' => 'j.nom', 'coffre' => 'c.nom', 'marque' => 'j.marque', 'categorie' => 'cat.libelle', 'etat' => 'et.libelle',
        'statut' => 'j.statut_cache', 'prix' => 'j.prix_acquisition', 'obtention' => 'j.obtention_date', 'recent' => 'j.id'];

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param array<string, mixed> $donnees */
    public function creer(string $code, array $donnees, int $coffreInitial, bool $aCompleter, ?int $auteur): int
    {
        $colonnes = implode(', ', self::CHAMPS);
        $marques = implode(', ', array_map(static fn (string $c): string => ':'.$c, self::CHAMPS));
        $this->connexion->pdo()->prepare("INSERT INTO coffre_jouets_jouets (code, {$colonnes}, coffre_initial_id, a_completer, cree_par) VALUES (:code, {$marques}, :initial, :completer, :auteur)")
            ->execute(['code' => $code, 'initial' => $coffreInitial, 'completer' => $aCompleter ? 1 : 0, 'auteur' => $auteur] + self::valeurs($donnees));

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return bool faux si la fiche a changé entre-temps
     */
    public function modifier(int $id, int $version, array $donnees): bool
    {
        $champs = array_values(array_filter(self::CHAMPS, static fn (string $c): bool => 'coffre_id' !== $c));
        $affectations = implode(', ', array_map(static fn (string $c): string => $c.' = :'.$c, $champs));
        $valeurs = self::valeurs($donnees);
        unset($valeurs['coffre_id']);
        $requete = $this->connexion->pdo()->prepare("UPDATE coffre_jouets_jouets SET {$affectations}, version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL");
        $requete->execute(['id' => $id, 'version' => $version] + $valeurs);

        return 1 === $requete->rowCount();
    }

    /** @param array<string, mixed> $colonnes colonnes simples (coffre, sortie, statut, corbeille…) */
    public function mettreAJour(int $id, array $colonnes): void
    {
        $affectations = implode(', ', array_map(static fn (string $c): string => $c.' = :'.$c, array_keys($colonnes)));
        $this->connexion->pdo()->prepare("UPDATE coffre_jouets_jouets SET {$affectations}, version = version + 1 WHERE id = :id")->execute(['id' => $id] + $colonnes);
    }

    /** @return array<string, mixed>|null */
    public function parCode(string $code, bool $corbeilleComprise = false): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE j.code = BINARY :code'.($corbeilleComprise ? '' : ' AND j.supprime_le IS NULL'));
        $requete->execute(['code' => $code]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @return array<string, mixed>|null */
    public function parId(int $id, bool $corbeilleComprise = false, bool $verrouiller = false): ?array
    {
        if ($verrouiller) {
            $this->connexion->pdo()->prepare('SELECT id FROM coffre_jouets_jouets WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
        }
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE j.id = :id'.($corbeilleComprise ? '' : ' AND j.supprime_le IS NULL'));
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /**
     * @param list<string> $codes
     *
     * @return list<array<string, mixed>>
     */
    public function parCodes(array $codes): array
    {
        if ([] === $codes) {
            return [];
        }
        $marques = implode(', ', array_fill(0, \count($codes), '?'));
        $requete = $this->connexion->pdo()->prepare(self::SELECT." WHERE j.code IN ({$marques}) AND j.supprime_le IS NULL ORDER BY j.nom");
        $requete->execute(array_values($codes));

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Recherche paginée. Filtres : voir FiltresJouets (conditions SQL déjà construites).
     *
     * @param array{0: list<string>, 1: array<string, mixed>} $conditions
     *
     * @return array{elements: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function rechercher(array $conditions, int $page, string $tri = 'recent', bool $croissant = false, int $parPage = self::PAR_PAGE): array
    {
        [$where, $parametres] = $conditions;
        $clause = [] === $where ? '' : ' WHERE '.implode(' AND ', $where);
        $compte = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM coffre_jouets_jouets j JOIN coffre_jouets_coffres c ON c.id = j.coffre_id LEFT JOIN listes_valeurs cat ON cat.id = j.categorie_id LEFT JOIN listes_valeurs et ON et.id = j.etat_id'.$clause);
        $compte->execute($parametres);
        $total = (int) $compte->fetchColumn();
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $ordre = (self::TRIS[$tri] ?? 'j.id').($croissant ? ' ASC' : ' DESC').', j.id DESC';
        $requete = $this->connexion->pdo()->prepare(self::SELECT.$clause.' ORDER BY '.$ordre.' LIMIT '.$parPage.' OFFSET '.(($page - 1) * $parPage));
        $requete->execute($parametres);

        return ['elements' => $requete->fetchAll(\PDO::FETCH_ASSOC), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Toutes les lignes qui répondent aux conditions (export, tableau de bord).
     *
     * @param array{0: list<string>, 1: array<string, mixed>} $conditions
     *
     * @return list<array<string, mixed>>
     */
    public function toutes(array $conditions): array
    {
        [$where, $parametres] = $conditions;
        $requete = $this->connexion->pdo()->prepare(self::SELECT.([] === $where ? '' : ' WHERE '.implode(' AND ', $where)).' ORDER BY j.nom, j.id');
        $requete->execute($parametres);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return list<string> marques déjà saisies (hors corbeille), pour le filtre */
    public function marques(): array
    {
        return array_map('strval', $this->connexion->pdo()->query('SELECT DISTINCT marque FROM coffre_jouets_jouets WHERE supprime_le IS NULL AND marque IS NOT NULL ORDER BY marque LIMIT 200')->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @return list<int> années d'obtention présentes (hors corbeille), de la plus récente à la plus ancienne */
    public function anneesObtention(): array
    {
        return array_map('intval', $this->connexion->pdo()->query('SELECT DISTINCT YEAR(obtention_date) FROM coffre_jouets_jouets WHERE supprime_le IS NULL AND obtention_date IS NOT NULL ORDER BY 1 DESC')->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @return list<array<string, mixed>> derniers jouets ajoutés (hors corbeille et sortis) */
    public function recents(int $limite = 6): array
    {
        return $this->connexion->pdo()->query(self::SELECT." WHERE j.supprime_le IS NULL AND j.statut_cache IN ('en_possession', 'prete') ORDER BY j.id DESC LIMIT ".max(1, $limite))->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Coffre du dernier jouet enregistré par ce compte (proposé par défaut), s'il est encore actif. */
    public function dernierCoffreDe(int $auteur): ?int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT j.coffre_initial_id FROM coffre_jouets_jouets j JOIN coffre_jouets_coffres c ON c.id = j.coffre_initial_id
            WHERE j.cree_par = :auteur AND c.actif = 1 ORDER BY j.id DESC LIMIT 1');
        $requete->execute(['auteur' => $auteur]);
        $id = $requete->fetchColumn();

        return false === $id ? null : (int) $id;
    }

    public function nombreACompleter(): int
    {
        return (int) $this->connexion->pdo()->query("SELECT COUNT(*) FROM coffre_jouets_jouets WHERE supprime_le IS NULL AND a_completer = 1 AND statut_cache IN ('en_possession', 'prete')")->fetchColumn();
    }

    public function nombreDansLaCorbeille(): int
    {
        return (int) $this->connexion->pdo()->query('SELECT COUNT(*) FROM coffre_jouets_jouets WHERE supprime_le IS NOT NULL')->fetchColumn();
    }

    /** @return array<string, int> nombre de jouets par statut (hors corbeille) */
    public function nombresParStatut(): array
    {
        $nombres = [];
        foreach ($this->connexion->pdo()->query('SELECT statut_cache, COUNT(*) FROM coffre_jouets_jouets WHERE supprime_le IS NULL GROUP BY statut_cache')->fetchAll(\PDO::FETCH_NUM) as [$statut, $nombre]) {
            $nombres[(string) $statut] = (int) $nombre;
        }

        return $nombres;
    }

    /**
     * Proches d'un jouet, dans leur ordre, avec leur nom et leur part (centimes, ou null).
     *
     * @return list<array{tiers_id: int, nom: string, part: ?int, anonymise: bool}>
     */
    public function proches(int $jouetId): array
    {
        return $this->prochesDe([$jouetId])[$jouetId] ?? [];
    }

    /**
     * @param list<int> $jouetIds
     *
     * @return array<int, list<array{tiers_id: int, nom: string, part: ?int, anonymise: bool}>>
     */
    public function prochesDe(array $jouetIds): array
    {
        if ([] === $jouetIds) {
            return [];
        }
        $marques = implode(', ', array_fill(0, \count($jouetIds), '?'));
        $requete = $this->connexion->pdo()->prepare("SELECT x.jouet_id, x.tiers_id, x.part, t.nom, t.prenom, t.anonymise_le FROM coffre_jouets_proches x JOIN tiers t ON t.id = x.tiers_id
            WHERE x.jouet_id IN ({$marques}) ORDER BY x.jouet_id, x.ordre, x.tiers_id");
        $requete->execute(array_values($jouetIds));
        $proches = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $prenom = null === $l['prenom'] ? '' : trim((string) $l['prenom']);
            $proches[(int) $l['jouet_id']][] = ['tiers_id' => (int) $l['tiers_id'], 'nom' => ('' === $prenom ? '' : $prenom.' ').$l['nom'],
                'part' => null === $l['part'] ? null : (int) round((float) $l['part'] * 100), 'anonymise' => null !== $l['anonymise_le']];
        }

        return $proches;
    }

    /**
     * Remplace les proches d'un jouet.
     *
     * @param list<array{tiers_id: int, part: ?int}> $proches dans l'ordre
     */
    public function remplacerProches(int $jouetId, array $proches): void
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('DELETE FROM coffre_jouets_proches WHERE jouet_id = :id')->execute(['id' => $jouetId]);
        $insertion = $pdo->prepare('INSERT INTO coffre_jouets_proches (jouet_id, tiers_id, part, ordre) VALUES (:jouet, :tiers, :part, :ordre)');
        foreach ($proches as $i => $p) {
            $insertion->execute(['jouet' => $jouetId, 'tiers' => $p['tiers_id'], 'part' => null === $p['part'] ? null : \sprintf('%d.%02d', intdiv($p['part'], 100), $p['part'] % 100), 'ordre' => $i]);
        }
    }

    /**
     * Jouets qui peuvent être prêtés : en possession, hors corbeille, sans prêt en cours.
     *
     * @return list<array{id: int, code: string, nom: string, coffre_nom: string}>
     */
    public function pretables(): array
    {
        $lignes = $this->connexion->pdo()->query('SELECT j.id, j.code, j.nom, c.nom AS coffre_nom FROM coffre_jouets_jouets j JOIN coffre_jouets_coffres c ON c.id = j.coffre_id
            WHERE j.supprime_le IS NULL AND j.sortie_type IS NULL AND NOT EXISTS (SELECT 1 FROM coffre_jouets_prets p WHERE p.jouet_id = j.id AND p.en_cours = 1)
            ORDER BY c.nom, j.nom LIMIT 500')->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'code' => (string) $l['code'], 'nom' => (string) $l['nom'], 'coffre_nom' => (string) $l['coffre_nom']], $lignes);
    }

    /**
     * Jouets proposés au public : en possession, hors corbeille, sans prêt, case « Proposer au public » cochée.
     *
     * @return list<array<string, mixed>>
     */
    public function publics(int $page, int $parPage = self::PAR_PAGE): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT." WHERE j.public = 1 AND j.supprime_le IS NULL AND j.sortie_type IS NULL AND j.statut_cache = 'en_possession'
            ORDER BY j.nom LIMIT ".$parPage.' OFFSET '.(max(0, $page - 1) * $parPage));
        $requete->execute();

        return array_values(array_filter($requete->fetchAll(\PDO::FETCH_ASSOC), 'is_array'));
    }

    public function nombrePublics(): int
    {
        return (int) $this->connexion->pdo()->query("SELECT COUNT(*) FROM coffre_jouets_jouets WHERE public = 1 AND supprime_le IS NULL AND sortie_type IS NULL AND statut_cache = 'en_possession'")->fetchColumn();
    }

    /** Vrai si un prêt est en cours pour ce jouet. */
    public function pretEnCours(int $jouetId): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM coffre_jouets_prets WHERE jouet_id = :id AND en_cours = 1');
        $requete->execute(['id' => $jouetId]);

        return (int) $requete->fetchColumn() > 0;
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
            $v = $donnees[$champ] ?? null;
            $valeurs[$champ] = \is_bool($v) ? ($v ? 1 : 0) : $v;
        }

        return $valeurs;
    }
}
