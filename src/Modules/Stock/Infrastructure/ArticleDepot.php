<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Service\ChampsPersonnalises;
use PortailAsso\Modules\Stock\Domain\Article\Article;
use PortailAsso\Modules\Stock\Domain\Article\EtatArticle;
use PortailAsso\Modules\Stock\Domain\Article\SaisieArticle;
use PortailAsso\Modules\Stock\Domain\Article\TypeMouvementArticle;

/**
 * Articles, quantités par lieu, mouvements et pièces consommées par les
 * interventions (DATABASE.md §5, §7, §8). Les quantités se lisent et s'écrivent
 * en chaînes décimales « 1.50 ».
 */
final class ArticleDepot
{
    public const PAR_PAGE = 50;

    private const COLONNES = 'a.id, a.code, a.designation, a.categorie_id, a.marque, a.reference, a.unite_id, a.etat, a.seuil_alerte, a.prix_unitaire, a.commentaire, a.version, a.supprime_le, a.champs_perso, a.a_completer';

    /** Total d'un article, tous lieux confondus. */
    private const TOTAL = '(SELECT COALESCE(SUM(q.quantite), 0) FROM stock_articles_quantites q WHERE q.article_id = a.id)';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** Marque ou démarque une pièce « à compléter » (ADR 0027). */
    public function definirACompleter(int $id, bool $aCompleter): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_articles SET a_completer = :valeur WHERE id = :id')->execute(['id' => $id, 'valeur' => $aCompleter ? 1 : 0]);
    }

    public function nombreACompleter(): int
    {
        return (int) $this->connexion->pdo()->query('SELECT COUNT(*) FROM stock_articles WHERE a_completer = 1 AND supprime_le IS NULL')->fetchColumn();
    }

    public function parId(int $id): ?Article
    {
        return $this->un('a.id = :id', ['id' => $id]);
    }

    public function parCode(string $code): ?Article
    {
        return $this->un('a.code = :code', ['code' => $code]);
    }

    public function creer(SaisieArticle $s, int $auteurId): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_articles (designation, categorie_id, marque, reference, unite_id, etat, seuil_alerte, prix_unitaire, commentaire, champs_perso, recherche_texte, cree_par) '
            .'VALUES (:designation, :categorie, :marque, :reference, :unite, :etat, :seuil, :prix, :commentaire, :champs, \'\', :auteur)')
            ->execute(self::valeurs($s) + ['auteur' => $auteurId]);
        $id = (int) $pdo->lastInsertId();
        $code = Article::codeDe($id);
        $pdo->prepare('UPDATE stock_articles SET code = :code, recherche_texte = :recherche WHERE id = :id')->execute(['id' => $id, 'code' => $code, 'recherche' => $s->texteRecherche($code)]);

        return $id;
    }

    public function modifier(Article $a, int $version, SaisieArticle $s): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_articles SET designation = :designation, categorie_id = :categorie, marque = :marque, reference = :reference, '
            .'unite_id = :unite, etat = :etat, seuil_alerte = :seuil, prix_unitaire = :prix, commentaire = :commentaire, champs_perso = :champs, recherche_texte = :recherche, version = version + 1 '
            .'WHERE id = :id AND version = :version');
        $requete->execute(self::valeurs($s) + ['id' => $a->id, 'version' => $version, 'recherche' => $s->texteRecherche($a->code)]);

        return 1 === $requete->rowCount();
    }

    /**
     * Quantité d'un article dans un lieu, verrouillée jusqu'à la fin de la transaction
     * (la ligne est créée à zéro si besoin, pour que le verrou porte sur quelque chose).
     */
    public function quantiteVerrouillee(int $articleId, int $lieuId): string
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT IGNORE INTO stock_articles_quantites (article_id, lieu_id, quantite) VALUES (:article, :lieu, 0)')->execute(['article' => $articleId, 'lieu' => $lieuId]);
        $requete = $pdo->prepare('SELECT quantite FROM stock_articles_quantites WHERE article_id = :article AND lieu_id = :lieu FOR UPDATE');
        $requete->execute(['article' => $articleId, 'lieu' => $lieuId]);

        return (string) $requete->fetchColumn();
    }

    /**
     * Ajoute (ou retire, si négatif) une quantité dans un lieu. La ligne existe : elle a
     * été créée et verrouillée par `quantiteVerrouillee` (un INSERT … ON DUPLICATE KEY
     * ferait vérifier le CHECK ≥ 0 sur la valeur insérée, négative pour une sortie).
     */
    public function modifierQuantite(int $articleId, int $lieuId, string $delta): void
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_articles_quantites SET quantite = quantite + :delta WHERE article_id = :article AND lieu_id = :lieu');
        $requete->execute(['article' => $articleId, 'lieu' => $lieuId, 'delta' => $delta]);
        if (1 !== $requete->rowCount() && '0.00' !== $delta) {
            throw new \LogicException('Quantité non verrouillée avant modification.');
        }
    }

    /** @return list<array{lieu_id: int, lieu: string, quantite: string}> lieux où l'article est présent */
    public function quantites(int $articleId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT q.lieu_id, l.nom, q.quantite FROM stock_articles_quantites q JOIN stock_lieux l ON l.id = q.lieu_id '
            .'WHERE q.article_id = :article AND q.quantite > 0 ORDER BY l.nom');
        $requete->execute(['article' => $articleId]);

        return array_map(static fn (array $l): array => ['lieu_id' => (int) $l['lieu_id'], 'lieu' => (string) $l['nom'], 'quantite' => (string) $l['quantite']], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function total(int $articleId): string
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COALESCE(SUM(quantite), 0) FROM stock_articles_quantites WHERE article_id = :article');
        $requete->execute(['article' => $articleId]);

        return number_format((float) $requete->fetchColumn(), 2, '.', '');
    }

    /** @param array<string, int|string|null> $liens destination, intervention, tiers, objet, type_sortie, prix_total, motif */
    public function ajouterMouvement(int $articleId, TypeMouvementArticle $type, int $lieuId, string $quantite, int $auteurId, array $liens = []): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_mouvements_articles (article_id, type, date, lieu_id, lieu_destination_id, quantite, intervention_id, tiers_id, objet_source_id, '
            .'type_sortie_id, prix_total, motif, cree_par) VALUES (:article, :type, UTC_TIMESTAMP(), :lieu, :destination, :quantite, :intervention, :tiers, :objet, :sortie, :prix, :motif, :auteur)')
            ->execute([
                'article' => $articleId,
                'type' => $type->value,
                'lieu' => $lieuId,
                'destination' => $liens['destination'] ?? null,
                'quantite' => $quantite,
                'intervention' => $liens['intervention'] ?? null,
                'tiers' => $liens['tiers'] ?? null,
                'objet' => $liens['objet'] ?? null,
                'sortie' => $liens['type_sortie'] ?? null,
                'prix' => $liens['prix_total'] ?? null,
                'motif' => $liens['motif'] ?? null,
                'auteur' => $auteurId,
            ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Derniers mouvements d'un article (fiche).
     *
     * @return list<array<string, mixed>>
     */
    public function mouvements(int $articleId, int $limite = 50): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT m.id, m.type, m.date, m.quantite, m.motif, m.prix_total, m.tiers_id, l.nom AS lieu, d.nom AS destination, '
            .'u.nom_affiche AS auteur, s.libelle AS type_sortie, i.id AS intervention_id, o.code AS objet_source FROM stock_mouvements_articles m '
            .'JOIN stock_lieux l ON l.id = m.lieu_id LEFT JOIN stock_lieux d ON d.id = m.lieu_destination_id JOIN utilisateurs u ON u.id = m.cree_par '
            .'LEFT JOIN listes_valeurs s ON s.id = m.type_sortie_id LEFT JOIN stock_interventions i ON i.id = m.intervention_id LEFT JOIN stock_objets o ON o.id = m.objet_source_id '
            .'WHERE m.article_id = :article ORDER BY m.date DESC, m.id DESC LIMIT '.$limite);
        $requete->execute(['article' => $articleId]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Liste filtrée : total par article et unité.
     *
     * @param array{q?: string, categorie?: int, a_recommander?: bool, a_completer?: bool, lieu?: int} $filtres
     * @param array{0: list<string>, 1: array<string, int|string|float>} $champs conditions sur les champs personnalisés (FiltresChamps)
     *
     * @return array{0: list<array{article: Article, total: string, unite: string, categorie: string}>, 1: int}
     */
    public function rechercher(array $filtres, int $page, array $champs = [[], []]): array
    {
        $where = ['a.supprime_le IS NULL', ...$champs[0]];
        $parametres = $champs[1];
        $q = mb_strtolower(trim($filtres['q'] ?? ''));
        if ('' !== $q) {
            $where[] = 'a.recherche_texte LIKE :q';
            $parametres['q'] = '%'.addcslashes($q, '%_\\').'%';
        }
        if (($filtres['categorie'] ?? 0) > 0) {
            $where[] = 'a.categorie_id = :categorie';
            $parametres['categorie'] = $filtres['categorie'];
        }
        if (($filtres['lieu'] ?? 0) > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM stock_articles_quantites ql WHERE ql.article_id = a.id AND ql.lieu_id = :lieu AND ql.quantite > 0)';
            $parametres['lieu'] = $filtres['lieu'];
        }
        if ($filtres['a_completer'] ?? false) {
            $where[] = 'a.a_completer = 1';
        }
        if ($filtres['a_recommander'] ?? false) {
            $where[] = 'a.seuil_alerte IS NOT NULL AND '.self::TOTAL.' < a.seuil_alerte';
        }
        $condition = implode(' AND ', $where);
        $pdo = $this->connexion->pdo();
        $compte = $pdo->prepare("SELECT COUNT(*) FROM stock_articles a WHERE {$condition}");
        $compte->execute($parametres);
        $total = (int) $compte->fetchColumn();
        $requete = $pdo->prepare('SELECT '.self::COLONNES.', '.self::TOTAL.' AS total, u.libelle AS unite, c.libelle AS categorie FROM stock_articles a '
            ."JOIN listes_valeurs u ON u.id = a.unite_id JOIN listes_valeurs c ON c.id = a.categorie_id WHERE {$condition} ORDER BY a.designation, a.id "
            .'LIMIT '.self::PAR_PAGE.' OFFSET '.(max(1, $page) - 1) * self::PAR_PAGE);
        $requete->execute($parametres);

        return [array_map(static fn (array $l): array => ['article' => self::hydrater($l), 'total' => (string) $l['total'], 'unite' => (string) $l['unite'], 'categorie' => (string) $l['categorie']],
            $requete->fetchAll(\PDO::FETCH_ASSOC)), $total];
    }

    /**
     * Articles sous leur seuil (« à recommander »), les plus bas d'abord.
     *
     * @return list<array{article: Article, total: string, unite: string, categorie: string}>
     */
    public function aRecommander(int $limite = 10): array
    {
        $requete = $this->connexion->pdo()->query('SELECT '.self::COLONNES.', '.self::TOTAL.' AS total, u.libelle AS unite, c.libelle AS categorie FROM stock_articles a '
            .'JOIN listes_valeurs u ON u.id = a.unite_id JOIN listes_valeurs c ON c.id = a.categorie_id '
            .'WHERE a.supprime_le IS NULL AND a.seuil_alerte IS NOT NULL AND '.self::TOTAL.' < a.seuil_alerte ORDER BY '.self::TOTAL.' / NULLIF(a.seuil_alerte, 0), a.designation LIMIT '.$limite);

        return array_map(static fn (array $l): array => ['article' => self::hydrater($l), 'total' => (string) $l['total'], 'unite' => (string) $l['unite'], 'categorie' => (string) $l['categorie']],
            $requete ? $requete->fetchAll(\PDO::FETCH_ASSOC) : []);
    }

    public function nombreARecommander(): int
    {
        $requete = $this->connexion->pdo()->query('SELECT COUNT(*) FROM stock_articles a WHERE a.supprime_le IS NULL AND a.seuil_alerte IS NOT NULL AND '.self::TOTAL.' < a.seuil_alerte');

        return $requete ? (int) $requete->fetchColumn() : 0;
    }

    /**
     * Choix « article dans un lieu » en stock (pièce consommée par une intervention).
     *
     * @return list<array{valeur: string, libelle: string}> valeur « article:lieu »
     */
    public function choixEnStock(): array
    {
        $requete = $this->connexion->pdo()->query('SELECT a.id, a.code, a.designation, l.id AS lieu_id, l.nom AS lieu, q.quantite, u.libelle AS unite FROM stock_articles_quantites q '
            .'JOIN stock_articles a ON a.id = q.article_id JOIN stock_lieux l ON l.id = q.lieu_id JOIN listes_valeurs u ON u.id = a.unite_id '
            .'WHERE q.quantite > 0 AND a.supprime_le IS NULL ORDER BY a.designation, l.nom LIMIT 1000');
        $choix = [];
        foreach ($requete ? $requete->fetchAll(\PDO::FETCH_ASSOC) : [] as $l) {
            $quantite = str_replace('.', ',', rtrim(rtrim((string) $l['quantite'], '0'), '.'));
            $choix[] = ['valeur' => $l['id'].':'.$l['lieu_id'], 'libelle' => $l['designation'].' ('.$l['code'].') — '.$l['lieu'].' : '.$quantite.' '.mb_strtolower((string) $l['unite'])];
        }

        return $choix;
    }

    /** @return list<array{valeur: string, libelle: string}> tous les articles (récupération de pièces) */
    public function choix(): array
    {
        $requete = $this->connexion->pdo()->query('SELECT id, code, designation, etat FROM stock_articles WHERE supprime_le IS NULL ORDER BY designation LIMIT 2000');

        return array_map(static fn (array $l): array => ['valeur' => (string) $l['id'], 'libelle' => $l['designation'].' ('.$l['code'].')'],
            $requete ? $requete->fetchAll(\PDO::FETCH_ASSOC) : []);
    }

    public function consommer(int $interventionId, int $articleId, int $lieuId, string $quantite, int $mouvementId): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_interventions_articles (intervention_id, article_id, lieu_id, quantite, mouvement_id) VALUES (:intervention, :article, :lieu, :quantite, :mouvement)')
            ->execute(['intervention' => $interventionId, 'article' => $articleId, 'lieu' => $lieuId, 'quantite' => $quantite, 'mouvement' => $mouvementId]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Pièces d'une intervention (retirées comprises, marquées).
     *
     * @return list<array{id: int, article_id: int, code: string, designation: string, lieu_id: int, lieu: string, quantite: string, unite: string, retiree: bool}>
     */
    public function pieces(int $interventionId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT p.id, p.article_id, a.code, a.designation, p.lieu_id, l.nom AS lieu, p.quantite, u.libelle AS unite, p.retire_le '
            .'FROM stock_interventions_articles p JOIN stock_articles a ON a.id = p.article_id JOIN stock_lieux l ON l.id = p.lieu_id JOIN listes_valeurs u ON u.id = a.unite_id '
            .'WHERE p.intervention_id = :intervention ORDER BY p.id');
        $requete->execute(['intervention' => $interventionId]);

        return array_map(static fn (array $l): array => [
            'id' => (int) $l['id'], 'article_id' => (int) $l['article_id'], 'code' => (string) $l['code'], 'designation' => (string) $l['designation'],
            'lieu_id' => (int) $l['lieu_id'], 'lieu' => (string) $l['lieu'], 'quantite' => (string) $l['quantite'], 'unite' => (string) $l['unite'], 'retiree' => null !== $l['retire_le'],
        ], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** Marque une pièce retirée ; false si elle l'était déjà (double clic, concurrence). */
    public function retirerPiece(int $pieceId, int $mouvementId): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_interventions_articles SET retire_le = UTC_TIMESTAMP(), mouvement_retrait_id = :mouvement WHERE id = :id AND retire_le IS NULL');
        $requete->execute(['id' => $pieceId, 'mouvement' => $mouvementId]);

        return 1 === $requete->rowCount();
    }

    /**
     * Pièces récupérées sur un objet (fiche objet).
     *
     * @return list<array<string, mixed>>
     */
    public function recupereesSur(int $objetId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT m.date, m.quantite, a.code, a.designation, u.libelle AS unite FROM stock_mouvements_articles m JOIN stock_articles a ON a.id = m.article_id '
            .'JOIN listes_valeurs u ON u.id = a.unite_id WHERE m.objet_source_id = :objet ORDER BY m.date DESC');
        $requete->execute(['objet' => $objetId]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Quantités recalculées depuis les mouvements, comparées aux quantités enregistrées.
     *
     * @return list<array{article_id: int, code: string, lieu_id: int, lieu: string, enregistree: string, calculee: string}> écarts seulement
     */
    public function ecarts(): array
    {
        $requete = $this->connexion->pdo()->query('SELECT c.article_id, a.code, c.lieu_id, l.nom AS lieu, COALESCE(q.quantite, 0) AS enregistree, c.calculee FROM ('
            .'SELECT article_id, lieu_id, SUM(effet) AS calculee FROM ('
            .'SELECT article_id, lieu_id, IF(type = \'transfert\', -quantite, quantite) AS effet FROM stock_mouvements_articles '
            .'UNION ALL SELECT article_id, lieu_destination_id, quantite FROM stock_mouvements_articles WHERE type = \'transfert\''
            .') e GROUP BY article_id, lieu_id '
            .'UNION SELECT q2.article_id, q2.lieu_id, 0 FROM stock_articles_quantites q2 WHERE NOT EXISTS (SELECT 1 FROM stock_mouvements_articles m '
            .'WHERE m.article_id = q2.article_id AND (m.lieu_id = q2.lieu_id OR m.lieu_destination_id = q2.lieu_id))'
            .') c JOIN stock_articles a ON a.id = c.article_id JOIN stock_lieux l ON l.id = c.lieu_id '
            .'LEFT JOIN stock_articles_quantites q ON q.article_id = c.article_id AND q.lieu_id = c.lieu_id WHERE COALESCE(q.quantite, 0) <> c.calculee ORDER BY a.code, l.nom');

        return array_map(static fn (array $l): array => [
            'article_id' => (int) $l['article_id'], 'code' => (string) $l['code'], 'lieu_id' => (int) $l['lieu_id'], 'lieu' => (string) $l['lieu'],
            'enregistree' => number_format((float) $l['enregistree'], 2, '.', ''), 'calculee' => number_format((float) $l['calculee'], 2, '.', ''),
        ], $requete ? $requete->fetchAll(\PDO::FETCH_ASSOC) : []);
    }

    /** Remplace la quantité enregistrée par la quantité recalculée (commande de recalcul). */
    public function corrigerQuantite(int $articleId, int $lieuId, string $quantite): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO stock_articles_quantites (article_id, lieu_id, quantite) VALUES (:article, :lieu, :quantite) '
            .'ON DUPLICATE KEY UPDATE quantite = VALUES(quantite)')->execute(['article' => $articleId, 'lieu' => $lieuId, 'quantite' => $quantite]);
    }

    /** @param array<string, int|string> $parametres */
    private function un(string $where, array $parametres): ?Article
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES." FROM stock_articles a WHERE {$where}");
        $requete->execute($parametres);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    /** @return array<string, string|int|null> */
    private static function valeurs(SaisieArticle $s): array
    {
        return [
            'designation' => $s->designation,
            'categorie' => $s->categorieId,
            'marque' => $s->marque,
            'reference' => $s->reference,
            'unite' => $s->uniteId,
            'etat' => $s->etat->value,
            'seuil' => $s->seuilAlerte,
            'prix' => $s->prixUnitaire,
            'commentaire' => $s->commentaire,
            'champs' => ChampsPersonnalises::encoder($s->champsPerso),
        ];
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Article
    {
        return new Article(
            (int) $l['id'],
            (string) $l['code'],
            (string) $l['designation'],
            (int) $l['categorie_id'],
            null === $l['marque'] ? null : (string) $l['marque'],
            null === $l['reference'] ? null : (string) $l['reference'],
            (int) $l['unite_id'],
            EtatArticle::from((string) $l['etat']),
            null === $l['seuil_alerte'] ? null : (string) $l['seuil_alerte'],
            null === $l['prix_unitaire'] ? null : (string) $l['prix_unitaire'],
            null === $l['commentaire'] ? null : (string) $l['commentaire'],
            (int) $l['version'],
            null !== $l['supprime_le'],
            ChampsPersonnalises::decoder($l['champs_perso'] ?? null),
            1 === (int) ($l['a_completer'] ?? 0),
        );
    }
}
