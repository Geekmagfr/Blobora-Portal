<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Vestiaire_enfants\Service\PorteeEnfants;

/**
 * Vêtements (`vestiaire_enfants_vetements`) : lecture avec leurs valeurs, leur enfant et leur
 * prêt actif ; recherche et filtres de la liste (Garde-Robe, phase 5).
 */
final class VetementDepot
{
    public const PAR_PAGE = 24;

    public const SELECT = 'SELECT v.*, e.prenom AS enfant_prenom, e.date_naissance AS enfant_naissance,
            cat.libelle AS categorie, cat.grille AS categorie_grille, ta.libelle AS taille, ag.libelle AS age,
            ma.libelle AS marque, co.libelle AS couleur, et.libelle AS etat,
            p.id AS pret_id, p.lot_pret AS pret_lot, p.retour_prevu AS pret_retour_prevu, p.retour_signale_le AS pret_signale_le,
            p.emprunteur_id AS pret_emprunteur_id, p.proprietaire_id AS pret_proprietaire_id, p.preteur_id AS pret_preteur_id, p.prete_le AS pret_prete_le
        FROM vestiaire_enfants_vetements v
        LEFT JOIN vestiaire_enfants_enfants e ON e.id = v.enfant_id
        JOIN vestiaire_enfants_valeurs cat ON cat.id = v.categorie_id
        LEFT JOIN vestiaire_enfants_valeurs ta ON ta.id = v.taille_id
        LEFT JOIN vestiaire_enfants_valeurs ag ON ag.id = v.age_id
        LEFT JOIN vestiaire_enfants_valeurs ma ON ma.id = v.marque_id
        LEFT JOIN vestiaire_enfants_valeurs co ON co.id = v.couleur_id
        LEFT JOIN vestiaire_enfants_valeurs et ON et.id = v.etat_id
        LEFT JOIN vestiaire_enfants_prets p ON p.vetement_actif_id = v.id';

    private const CHAMPS = ['nom', 'enfant_id', 'enfant_ref', 'proprietaire_id', 'localisation_id', 'categorie_id', 'taille_id', 'age_id', 'marque_id', 'couleur_id', 'etat_id', 'description'];

    /**
     * La portée des enfants (VDE-03) filtre chaque lecture sur les enfants que le compte de
     * la requête voit, et complète le prénom après la reprise dans Famille.
     */
    public function __construct(private readonly Connexion $connexion, private readonly PorteeEnfants $portee)
    {
    }

    /**
     * Titre affiché : le nom, sinon la catégorie.
     *
     * @param array<string, mixed> $v
     */
    public static function titre(array $v): string
    {
        $nom = trim((string) ($v['nom'] ?? ''));

        return '' !== $nom ? $nom : (string) ($v['categorie'] ?? '');
    }

    /** @param array<string, mixed> $donnees */
    public function creer(string $code, array $donnees, ?int $auteur): int
    {
        $colonnes = implode(', ', self::CHAMPS);
        $marques = implode(', ', array_map(static fn (string $c): string => ':'.$c, self::CHAMPS));
        $this->connexion->pdo()->prepare("INSERT INTO vestiaire_enfants_vetements (code, {$colonnes}, cree_par) VALUES (:code, {$marques}, :auteur)")
            ->execute(['code' => $code, 'auteur' => $auteur] + $this->valeurs($donnees));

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
        $requete = $this->connexion->pdo()->prepare("UPDATE vestiaire_enfants_vetements SET {$affectations}, version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL");
        $requete->execute(['id' => $id, 'version' => $version] + $this->valeurs($donnees));

        return 1 === $requete->rowCount();
    }

    /** @param array<string, mixed> $colonnes colonnes simples (statut, perte, archivage, localisation…) */
    public function mettreAJour(int $id, array $colonnes): void
    {
        $affectations = implode(', ', array_map(static fn (string $c): string => $c.' = :'.$c, array_keys($colonnes)));
        $this->connexion->pdo()->prepare("UPDATE vestiaire_enfants_vetements SET {$affectations}, version = version + 1 WHERE id = :id")->execute(['id' => $id] + $colonnes);
    }

    /** @return array<string, mixed>|null fiche hors corbeille (ou y compris, si demandé) */
    public function parCode(string $code, bool $corbeilleComprise = false): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE v.code = :code AND '.$this->portee->condition().($corbeilleComprise ? '' : ' AND v.supprime_le IS NULL'));
        $requete->execute(['code' => $code]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? $this->portee->nommerUne($ligne) : null;
    }

    /** @return array<string, mixed>|null */
    public function parId(int $id, bool $corbeilleComprise = false, bool $verrouiller = false): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE v.id = :id AND '.$this->portee->condition().($corbeilleComprise ? '' : ' AND v.supprime_le IS NULL').($verrouiller ? ' FOR UPDATE' : ''));
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? $this->portee->nommerUne($ligne) : null;
    }

    /**
     * @param list<string> $codes
     *
     * @return list<array<string, mixed>> fiches hors corbeille, dans l'ordre des codes
     */
    public function parCodes(array $codes): array
    {
        $codes = array_values(array_unique(array_filter($codes, static fn (string $c): bool => 1 === preg_match('/^[A-Za-z0-9]{10}$/', $c))));
        if ([] === $codes) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE v.supprime_le IS NULL AND '.$this->portee->condition().' AND v.code IN ('.implode(', ', array_fill(0, \count($codes), '?')).')');
        $requete->execute($codes);
        $parCode = [];
        foreach ($requete->fetchAll() as $l) {
            $parCode[(string) $l['code']] = $this->portee->nommerUne($l);
        }

        return array_values(array_filter(array_map(static fn (string $c): ?array => $parCode[$c] ?? null, $codes)));
    }

    /**
     * Recherche de la liste (Garde-Robe : 24 par page, plus récents d'abord).
     *
     * @param array<string, mixed> $f q, enfant, categorie, taille, proprietaire, localisation, couleur, pret (en_cours|en_retard),
     *                                ensemble, lot, statut (actif|perdu|archive|tous), ailleurs (foyer), public (bool)
     *
     * @return array{elements: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function rechercher(array $f, int $page, string $aujourdhui, int $parPage = self::PAR_PAGE): array
    {
        // Consultation publique : vêtements publiés, sans filtre de compte (aucun prénom n'y est montré).
        $ou = true === ($f['public'] ?? false) ? ['v.supprime_le IS NULL'] : ['v.supprime_le IS NULL', $this->portee->condition()];
        $p = [];
        $public = true === ($f['public'] ?? false);
        $statut = $public ? 'actif' : (string) ($f['statut'] ?? 'actif');
        if ('tous' !== $statut) {
            $ou[] = 'v.statut = ?';
            $p[] = \in_array($statut, ['actif', 'perdu', 'archive'], true) ? $statut : 'actif';
        }
        $texte = trim((string) ($f['q'] ?? ''));
        if ('' !== $texte) {
            foreach (preg_split('/\s+/u', mb_substr($texte, 0, 100)) ?: [] as $mot) {
                $comme = '%'.addcslashes($mot, '%_\\').'%';
                if ($public) {
                    // Public : seulement ce qui est affiché (fiche minimale).
                    $ou[] = '(v.nom LIKE ? OR cat.libelle LIKE ? OR co.libelle LIKE ? OR ta.libelle LIKE ?)';
                    array_push($p, $comme, $comme, $comme, $comme);
                } else {
                    // Prénom : dans l'ancienne table avant la reprise, dans le référentiel ensuite.
                    $prenoms = $this->portee->repris() ? $this->portee->parPrenom($mot) : [];
                    $prenom = $this->portee->repris() ? ([] === $prenoms ? '0 = 1' : 'v.enfant_ref IN ('.implode(', ', $prenoms).')') : 'e.prenom LIKE ?';
                    $ou[] = "(v.nom LIKE ? OR v.description LIKE ? OR cat.libelle LIKE ? OR ma.libelle LIKE ? OR co.libelle LIKE ? OR {$prenom})";
                    array_push($p, $comme, $comme, $comme, $comme, $comme);
                    if (!$this->portee->repris()) {
                        $p[] = $comme;
                    }
                }
            }
        }
        $colonnes = $public ? ['categorie' => 'v.categorie_id', 'taille' => 'v.taille_id', 'couleur' => 'v.couleur_id']
            : ['enfant' => 'v.'.$this->portee->colonne(), 'categorie' => 'v.categorie_id', 'taille' => 'v.taille_id', 'proprietaire' => 'v.proprietaire_id', 'localisation' => 'v.localisation_id', 'couleur' => 'v.couleur_id'];
        foreach ($colonnes as $cle => $colonne) {
            if ((int) ($f[$cle] ?? 0) > 0) {
                $ou[] = "{$colonne} = ?";
                $p[] = (int) $f[$cle];
            }
        }
        if (!$public) {
            if ('en_cours' === ($f['pret'] ?? '')) {
                $ou[] = 'p.id IS NOT NULL';
            } elseif ('en_retard' === ($f['pret'] ?? '')) {
                $ou[] = 'p.id IS NOT NULL AND p.retour_prevu < ? AND p.retour_signale_le IS NULL';
                $p[] = $aujourdhui;
            }
            foreach (['ensemble', 'lot'] as $type) {
                if ((int) ($f[$type] ?? 0) > 0) {
                    $ou[] = 'EXISTS (SELECT 1 FROM vestiaire_enfants_regroupements_vetements rx WHERE rx.vetement_id = v.id AND rx.regroupement_id = ? AND rx.type = ?)';
                    array_push($p, (int) $f[$type], $type);
                }
            }
            if ((int) ($f['ailleurs'] ?? 0) > 0) {
                $ou[] = '(v.localisation_id IS NULL OR v.localisation_id <> ?)';
                $p[] = (int) $f['ailleurs'];
            }
        }
        $where = ' WHERE '.implode(' AND ', $ou);
        $compte = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM ('.self::SELECT.$where.') x');
        $compte->execute($p);
        $total = (int) $compte->fetchColumn();
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $requete = $this->connexion->pdo()->prepare(self::SELECT.$where.' ORDER BY v.modifie_le DESC, v.id DESC LIMIT '.$parPage.' OFFSET '.(($page - 1) * $parPage));
        $requete->execute($p);

        return ['elements' => $this->portee->nommer(array_values(array_filter($requete->fetchAll(), 'is_array'))), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** @return list<array<string, mixed>> vêtements d'un regroupement (hors corbeille) */
    public function duRegroupement(int $regroupementId, bool $actifsSeulement = false): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' JOIN vestiaire_enfants_regroupements_vetements rv ON rv.vetement_id = v.id
            WHERE rv.regroupement_id = :id AND v.supprime_le IS NULL AND '.$this->portee->condition().($actifsSeulement ? " AND v.statut = 'actif'" : '').' ORDER BY rv.ajoute_le, v.id');
        $requete->execute(['id' => $regroupementId]);

        return $this->portee->nommer(array_values(array_filter($requete->fetchAll(), 'is_array')));
    }

    /** @return list<array<string, mixed>> derniers vêtements actifs */
    public function recents(int $limite = 8): array
    {
        return $this->portee->nommer(array_values(array_filter($this->connexion->pdo()->query(self::SELECT." WHERE v.supprime_le IS NULL AND {$this->portee->condition()} AND v.statut = 'actif' ORDER BY v.cree_le DESC, v.id DESC LIMIT ".max(1, $limite))->fetchAll(), 'is_array')));
    }

    /**
     * Chiffres de l'accueil de l'espace (Garde-Robe : tableau de bord).
     *
     * @return array{total: int, actifs: int, perdus: int, archives: int, corbeille: int, prets: int, retards: int, par_foyer: array<int, int>, sans_foyer: int}
     */
    public function chiffres(string $aujourdhui): array
    {
        $pdo = $this->connexion->pdo();
        $portee = $this->portee->condition('vestiaire_enfants_vetements');
        $s = $pdo->query("SELECT SUM(supprime_le IS NULL) AS total, SUM(supprime_le IS NULL AND statut = 'actif') AS actifs, SUM(supprime_le IS NULL AND statut = 'perdu') AS perdus,
            SUM(supprime_le IS NULL AND statut = 'archive') AS archives, SUM(supprime_le IS NOT NULL) AS corbeille FROM vestiaire_enfants_vetements WHERE {$portee}")->fetch();
        $prets = $pdo->prepare("SELECT COUNT(*) AS prets, SUM(p.retour_prevu < :jour AND p.retour_signale_le IS NULL) AS retards FROM vestiaire_enfants_prets p
            JOIN vestiaire_enfants_vetements v ON v.id = p.vetement_id WHERE p.statut = 'actif' AND {$this->portee->condition()}");
        $prets->execute(['jour' => $aujourdhui]);
        $pr = $prets->fetch();
        $parFoyer = [];
        $sansFoyer = 0;
        foreach ($pdo->query("SELECT localisation_id, COUNT(*) AS n FROM vestiaire_enfants_vetements WHERE supprime_le IS NULL AND statut = 'actif' AND {$portee} GROUP BY localisation_id")->fetchAll() as $l) {
            if (null === $l['localisation_id']) {
                $sansFoyer = (int) $l['n'];
            } else {
                $parFoyer[(int) $l['localisation_id']] = (int) $l['n'];
            }
        }

        return [
            'total' => (int) ($s['total'] ?? 0), 'actifs' => (int) ($s['actifs'] ?? 0), 'perdus' => (int) ($s['perdus'] ?? 0),
            'archives' => (int) ($s['archives'] ?? 0), 'corbeille' => (int) ($s['corbeille'] ?? 0),
            'prets' => (int) ($pr['prets'] ?? 0), 'retards' => (int) ($pr['retards'] ?? 0), 'par_foyer' => $parFoyer, 'sans_foyer' => $sansFoyer,
        ];
    }

    /**
     * Vêtements d'un enfant du référentiel commun (fiche de l'enfant dans Famille), hors corbeille.
     *
     * @return list<array{code: string, titre: string, statut: string}>
     */
    public function deLEnfant(int $enfantRef, int $limite = 50): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT v.code, v.nom, v.statut, cat.libelle AS categorie FROM vestiaire_enfants_vetements v
            JOIN vestiaire_enfants_valeurs cat ON cat.id = v.categorie_id WHERE v.enfant_ref = :enfant AND v.supprime_le IS NULL ORDER BY v.modifie_le DESC LIMIT '.max(1, $limite));
        $requete->execute(['enfant' => $enfantRef]);

        return array_map(static fn (array $l): array => ['code' => (string) $l['code'], 'titre' => self::titre($l), 'statut' => (string) $l['statut']], $requete->fetchAll());
    }

    /** Vêtements (corbeille comprise) qui désignent cet enfant du référentiel commun. */
    public function nombreDeLEnfant(int $enfantRef): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM vestiaire_enfants_vetements WHERE enfant_ref = :enfant');
        $requete->execute(['enfant' => $enfantRef]);

        return (int) $requete->fetchColumn();
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    private function valeurs(array $donnees): array
    {
        $valeurs = [];
        foreach (self::CHAMPS as $c) {
            $valeurs[$c] = $donnees[$c] ?? null;
        }
        // « enfant_id » désigne l'enfant choisi ; après la reprise, il s'écrit dans enfant_ref.
        if ($this->portee->repris()) {
            $valeurs['enfant_ref'] = $valeurs['enfant_id'];
            $valeurs['enfant_id'] = null;
        } else {
            // Reprise en cours : garder la correspondance déjà faite pour cet enfant (sinon nulle).
            $correspondance = $this->connexion->pdo()->prepare('SELECT famille_enfant_id FROM vestiaire_enfants_enfants WHERE id = :id');
            $correspondance->execute(['id' => (int) $valeurs['enfant_id']]);
            $famille = $correspondance->fetchColumn();
            $valeurs['enfant_ref'] = false === $famille || null === $famille ? null : (int) $famille;
        }

        return $valeurs;
    }
}
