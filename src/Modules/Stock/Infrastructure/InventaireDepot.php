<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Stock\Domain\Inventaire\DecisionInventaire;
use PortailAsso\Modules\Stock\Domain\Inventaire\Inventaire;
use PortailAsso\Modules\Stock\Domain\Inventaire\StatutInventaire;

/** Tables `stock_inventaires`, `stock_inventaires_objets`, `stock_inventaires_articles` (DATABASE.md §8.1). */
final class InventaireDepot
{
    private const COLONNES = 'id, lieu_id, statut, commentaire, ouvert_par, ouvert_le, clos_le, version';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function parId(int $id): ?Inventaire
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM stock_inventaires WHERE id = :id');
        $requete->execute(['id' => $id]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydrater($l) : null;
    }

    public function enCoursPour(int $lieuId): ?Inventaire
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM stock_inventaires WHERE lieu_en_cours_id = :lieu');
        $requete->execute(['lieu' => $lieuId]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydrater($l) : null;
    }

    /**
     * Ouvre l'inventaire et fige les attendus. Lève une PDOException 23000 si un inventaire est déjà en cours pour ce lieu.
     */
    public function ouvrir(int $lieuId, ?string $commentaire, int $auteurId): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_inventaires (lieu_id, lieu_en_cours_id, commentaire, ouvert_par) VALUES (:lieu, :lieu2, :commentaire, :auteur)')
            ->execute(['lieu' => $lieuId, 'lieu2' => $lieuId, 'commentaire' => $commentaire, 'auteur' => $auteurId]);
        $id = (int) $pdo->lastInsertId();
        // Objets physiquement attendus : ni prêtés, ni sortis, ni à la corbeille, ni rendus à leur propriétaire.
        $pdo->prepare('INSERT INTO stock_inventaires_objets (inventaire_id, objet_id, attendu) SELECT :inv, id, 1 FROM stock_objets '
            ."WHERE lieu_id = :lieu AND supprime_le IS NULL AND disponibilite_cache NOT IN ('prete', 'sorti', 'corbeille') AND (confie_etape IS NULL OR confie_etape <> 'rendu')")
            ->execute(['inv' => $id, 'lieu' => $lieuId]);
        $pdo->prepare('INSERT INTO stock_inventaires_articles (inventaire_id, article_id, quantite_attendue) SELECT :inv, q.article_id, q.quantite '
            .'FROM stock_articles_quantites q JOIN stock_articles a ON a.id = q.article_id WHERE q.lieu_id = :lieu AND q.quantite <> 0 AND a.supprime_le IS NULL')
            ->execute(['inv' => $id, 'lieu' => $lieuId]);

        return $id;
    }

    /**
     * Pointe un objet : attendu ou non (alors ajouté). Renvoie false s'il était déjà pointé.
     */
    public function pointer(int $inventaireId, int $objetId, int $auteurId): bool
    {
        $pdo = $this->connexion->pdo();
        $requete = $pdo->prepare('UPDATE stock_inventaires_objets SET trouve_le = UTC_TIMESTAMP(), trouve_par = :auteur WHERE inventaire_id = :inv AND objet_id = :objet AND trouve_le IS NULL');
        $requete->execute(['inv' => $inventaireId, 'objet' => $objetId, 'auteur' => $auteurId]);
        if (1 === $requete->rowCount()) {
            return true;
        }
        $requete = $pdo->prepare('INSERT IGNORE INTO stock_inventaires_objets (inventaire_id, objet_id, attendu, trouve_le, trouve_par) VALUES (:inv, :objet, 0, UTC_TIMESTAMP(), :auteur)');
        $requete->execute(['inv' => $inventaireId, 'objet' => $objetId, 'auteur' => $auteurId]);

        return 1 === $requete->rowCount();
    }

    /** Annule un pointage fait par erreur (un objet non attendu disparaît de la liste). */
    public function depointer(int $inventaireId, int $objetId): bool
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('DELETE FROM stock_inventaires_objets WHERE inventaire_id = :inv AND objet_id = :objet AND attendu = 0')->execute(['inv' => $inventaireId, 'objet' => $objetId]);
        $requete = $pdo->prepare('UPDATE stock_inventaires_objets SET trouve_le = NULL, trouve_par = NULL WHERE inventaire_id = :inv AND objet_id = :objet AND attendu = 1');
        $requete->execute(['inv' => $inventaireId, 'objet' => $objetId]);

        return true;
    }

    public function compter(int $inventaireId, int $articleId, ?string $quantite, int $auteurId): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO stock_inventaires_articles (inventaire_id, article_id, quantite_attendue, quantite_comptee, compte_par, compte_le) '
            .'VALUES (:inv, :article, 0, :quantite, :auteur, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE quantite_comptee = VALUES(quantite_comptee), compte_par = VALUES(compte_par), compte_le = VALUES(compte_le)')
            ->execute(['inv' => $inventaireId, 'article' => $articleId, 'quantite' => $quantite, 'auteur' => $auteurId]);
    }

    public function noterDecision(int $inventaireId, int $objetId, DecisionInventaire $decision, ?int $lieuId): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_inventaires_objets SET decision = :decision, lieu_destination_id = :lieu WHERE inventaire_id = :inv AND objet_id = :objet')
            ->execute(['inv' => $inventaireId, 'objet' => $objetId, 'decision' => $decision->value, 'lieu' => $lieuId]);
    }

    /** @return bool false si la version a changé entre-temps ou s'il n'est plus en cours */
    public function terminer(Inventaire $inventaire, int $version, StatutInventaire $statut, int $auteurId): bool
    {
        $requete = $this->connexion->pdo()->prepare("UPDATE stock_inventaires SET statut = :statut, lieu_en_cours_id = NULL, clos_par = :auteur, clos_le = UTC_TIMESTAMP(), version = version + 1 WHERE id = :id AND version = :version AND statut = 'en_cours'");
        $requete->execute(['id' => $inventaire->id, 'version' => $version, 'statut' => $statut->value, 'auteur' => $auteurId]);

        return 1 === $requete->rowCount();
    }

    public function toucher(Inventaire $inventaire): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_inventaires SET version = version + 1 WHERE id = :id')->execute(['id' => $inventaire->id]);
    }

    /**
     * Objets de l'inventaire avec leur état actuel.
     *
     * @return list<array{objet_id: int, code: string, designation: string, categorie: string, attendu: bool, trouve: bool, trouve_le: ?string, lieu_actuel_id: int, lieu_actuel: string, confie: bool, disponibilite: string, decision: ?string, lieu_destination_id: ?int, version: int}>
     */
    public function objets(int $inventaireId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT io.objet_id, o.code, o.designation, c.libelle AS categorie, io.attendu, io.trouve_le, o.lieu_id, l.nom AS lieu, o.detention, o.disponibilite_cache, '
            .'io.decision, io.lieu_destination_id, o.version FROM stock_inventaires_objets io JOIN stock_objets o ON o.id = io.objet_id JOIN stock_categories c ON c.id = o.categorie_id '
            .'JOIN stock_lieux l ON l.id = o.lieu_id WHERE io.inventaire_id = :id ORDER BY o.code');
        $requete->execute(['id' => $inventaireId]);

        return array_map(static fn (array $l): array => [
            'objet_id' => (int) $l['objet_id'],
            'code' => (string) $l['code'],
            'designation' => (string) $l['designation'],
            'categorie' => (string) $l['categorie'],
            'attendu' => 1 === (int) $l['attendu'],
            'trouve' => null !== $l['trouve_le'],
            'trouve_le' => null === $l['trouve_le'] ? null : (string) $l['trouve_le'],
            'lieu_actuel_id' => (int) $l['lieu_id'],
            'lieu_actuel' => (string) $l['lieu'],
            'confie' => 'confie' === $l['detention'],
            'disponibilite' => (string) $l['disponibilite_cache'],
            'decision' => null === $l['decision'] ? null : (string) $l['decision'],
            'lieu_destination_id' => null === $l['lieu_destination_id'] ? null : (int) $l['lieu_destination_id'],
            'version' => (int) $l['version'],
        ], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Articles comptés ou à compter, avec la quantité actuelle du lieu.
     *
     * @return list<array{article_id: int, code: string, designation: string, unite: string, attendue: string, comptee: ?string, actuelle: string}>
     */
    public function articles(int $inventaireId, int $lieuId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT ia.article_id, a.code, a.designation, u.libelle AS unite, ia.quantite_attendue, ia.quantite_comptee, '
            .'COALESCE((SELECT q.quantite FROM stock_articles_quantites q WHERE q.article_id = a.id AND q.lieu_id = :lieu), 0) AS actuelle '
            .'FROM stock_inventaires_articles ia JOIN stock_articles a ON a.id = ia.article_id JOIN listes_valeurs u ON u.id = a.unite_id '
            .'WHERE ia.inventaire_id = :id AND a.supprime_le IS NULL ORDER BY a.designation, a.id');
        $requete->execute(['id' => $inventaireId, 'lieu' => $lieuId]);

        return array_map(static fn (array $l): array => [
            'article_id' => (int) $l['article_id'],
            'code' => (string) $l['code'],
            'designation' => (string) $l['designation'],
            'unite' => (string) $l['unite'],
            'attendue' => (string) $l['quantite_attendue'],
            'comptee' => null === $l['quantite_comptee'] ? null : (string) $l['quantite_comptee'],
            'actuelle' => (string) $l['actuelle'],
        ], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * @return list<array{inventaire: Inventaire, lieu: string, attendus: int, trouves: int}>
     */
    public function liste(int $limite = 100): array
    {
        $requete = $this->connexion->pdo()->query('SELECT i.id, i.lieu_id, i.statut, i.commentaire, i.ouvert_par, i.ouvert_le, i.clos_le, i.version, l.nom AS lieu, '
            .'(SELECT COUNT(*) FROM stock_inventaires_objets io WHERE io.inventaire_id = i.id AND io.attendu = 1) AS attendus, '
            .'(SELECT COUNT(*) FROM stock_inventaires_objets io WHERE io.inventaire_id = i.id AND io.trouve_le IS NOT NULL) AS trouves '
            ."FROM stock_inventaires i JOIN stock_lieux l ON l.id = i.lieu_id ORDER BY i.statut <> 'en_cours', i.ouvert_le DESC, i.id DESC LIMIT ".$limite);

        return array_map(static fn (array $l): array => ['inventaire' => self::hydrater($l), 'lieu' => (string) $l['lieu'], 'attendus' => (int) $l['attendus'], 'trouves' => (int) $l['trouves']],
            $requete ? $requete->fetchAll(\PDO::FETCH_ASSOC) : []);
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Inventaire
    {
        $utc = new \DateTimeZone('UTC');

        return new Inventaire(
            (int) $l['id'],
            (int) $l['lieu_id'],
            StatutInventaire::from((string) $l['statut']),
            null === $l['commentaire'] ? null : (string) $l['commentaire'],
            (int) $l['ouvert_par'],
            new \DateTimeImmutable((string) $l['ouvert_le'], $utc),
            null === $l['clos_le'] ? null : new \DateTimeImmutable((string) $l['clos_le'], $utc),
            (int) $l['version'],
        );
    }
}
