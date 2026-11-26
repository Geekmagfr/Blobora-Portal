<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

/** ACCEPTANCE_TESTS 5.2, 5.3, 5.6 — migrations, valeurs par défaut, familles, catégories, lieux. */
final class ReferentielsTest extends StockInstalle
{
    public function testMigrationsEtValeursParDefaut(): void
    {
        self::assertSame(['0001', '0002', '0003', '0004', '0005', '0006', '0007', '0008', '0009', '0010', '0011', '0012', '0013'], $this->pdo->query("SELECT version FROM migrations WHERE composant = 'stock' ORDER BY version")->fetchAll(\PDO::FETCH_COLUMN));
        self::assertSame(['accessoire' => 'ACC', 'velo' => 'VELO'], $this->pdo->query('SELECT code, prefixe_code FROM stock_familles ORDER BY code')->fetchAll(\PDO::FETCH_KEY_PAIR));
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM stock_familles WHERE prochain_numero = 1'));
        self::assertSame(['accessoire' => 15, 'velo' => 11], array_map('intval', $this->pdo->query('SELECT f.code, COUNT(*) FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id GROUP BY f.code ORDER BY f.code')->fetchAll(\PDO::FETCH_KEY_PAIR)));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_lieux'), 'aucun lieu par défaut');

        $listes = $this->pdo->query('SELECT l.code, COUNT(v.id) FROM listes l LEFT JOIN listes_valeurs v ON v.liste_id = l.id GROUP BY l.code ORDER BY l.code')->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertSame([
            'core.qualite_tiers' => 7, 'stock.categorie_article' => 8, 'stock.destination' => 5, 'stock.etat' => 8,
            'stock.mode_caution' => 4, 'stock.mode_entree' => 6,
            'stock.priorite' => 4, 'stock.type_intervention' => 6, 'stock.type_lieu' => 7, 'stock.type_sortie' => 6, 'stock.unite' => 3,
        ], array_map('intval', $listes));
        self::assertSame(['À vérifier', 'Neuf', 'Très bon', 'Bon', 'Moyen', 'À réparer', 'Pour pièces', 'Hors service'], $this->pdo->query("SELECT v.libelle FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = 'stock.etat' ORDER BY v.ordre")->fetchAll(\PDO::FETCH_COLUMN));
        self::assertSame(['stock.destination/indeterminee', 'stock.etat/a_verifier', 'stock.etat/hors_service', 'stock.mode_entree/confie', 'stock.type_sortie/rendu_proprietaire', 'stock.type_sortie/vendu', 'stock.unite/piece'], $this->pdo->query("SELECT CONCAT(l.code, '/', v.code) FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE v.systeme = 1 ORDER BY 1")->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testPageDesReferentielsEtMenu(): void
    {
        $nav = $this->gestionnaire();
        $page = $nav->get('/stock/referentiels');
        self::assertSame(200, $page->statut());
        $texte = self::texte($page->corps());
        self::assertStringContainsString('Vélo préfixe VELO · 11 catégorie(s)', $texte);
        self::assertStringContainsString('États physiques', $texte);
        self::assertStringContainsString('href="/stock/referentiels"', $nav->get('/admin')->corps(), 'carte de la page Administration');
        self::assertStringContainsString('<span aria-current="page">Référentiels</span>', $page->corps(), 'fil d\'Ariane : Accueil › Administration › Référentiels');
        self::assertStringContainsString('href="/admin/listes"', $nav->get('/admin')->corps());

        $this->creerCompte('bernard', \PortailAsso\Core\Domain\Securite\Role::Benevole);
        $benevole = $this->navigateur(ip: '192.0.2.71');
        $benevole->connecter('bernard', self::MOT_DE_PASSE);
        $accueil = $benevole->get('/');
        self::assertStringNotContainsString('href="/stock/referentiels"', $accueil->corps());
        self::assertStringNotContainsString('href="/admin/listes"', $accueil->corps());
        self::assertSame(403, $benevole->get('/stock/lieux')->statut());
    }

    public function testFamilles(): void
    {
        $nav = $this->gestionnaire('/stock/familles/nouvelle');
        $refus = $nav->post('/stock/familles', ['libelle' => 'Trottinette', 'prefixe' => 'velo', 'pretable' => '1'], true, '/stock/familles/nouvelle');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('déjà utilisé par une autre famille', html_entity_decode($refus->corps()));
        self::assertSame(422, $nav->post('/stock/familles', ['libelle' => '', 'prefixe' => 'T-1'], true, '/stock/familles/nouvelle')->statut());

        $cree = $nav->post('/stock/familles', ['libelle' => 'Trottinette', 'prefixe' => 'trot'], true, '/stock/familles/nouvelle');
        self::assertSame(303, $cree->statut());
        self::assertSame('/stock/familles/trottinette', $cree->entete('Location'));
        $famille = $this->ligne("SELECT * FROM stock_familles WHERE code = 'trottinette'");
        self::assertSame(['TROT', 0, 30, 1], [$famille['prefixe_code'], (int) $famille['pretable'], (int) $famille['ordre'], (int) $famille['prochain_numero']]);

        $fiche = $nav->get('/stock/familles/trottinette');
        self::assertStringContainsString('Prochain code attribué : TROT-000001', self::texte($fiche->corps()));
        self::assertSame(303, $nav->post('/stock/familles/trottinette', ['libelle' => 'Trottinettes', 'prefixe' => 'TRO', 'pretable' => '1', 'version' => '1'], true, '/stock/familles/trottinette')->statut());
        self::assertSame(['Trottinettes', 'TRO', 1], [$this->ligne("SELECT libelle FROM stock_familles WHERE code = 'trottinette'")['libelle'], $this->ligne("SELECT prefixe_code FROM stock_familles WHERE code = 'trottinette'")['prefixe_code'], (int) $this->ligne("SELECT pretable FROM stock_familles WHERE code = 'trottinette'")['pretable']]);

        // Version périmée : 409, rien n'est écrit.
        $conflit = $nav->post('/stock/familles/trottinette', ['libelle' => 'Autre nom', 'prefixe' => 'TRO', 'version' => '1'], true, '/stock/familles/trottinette');
        self::assertSame(409, $conflit->statut());
        self::assertStringContainsString('modifiée entre-temps', html_entity_decode($conflit->corps()));

        // Dès qu'un code a été attribué, le préfixe est figé.
        $this->pdo->exec("UPDATE stock_familles SET prochain_numero = 5 WHERE code = 'velo'");
        $velo = $nav->get('/stock/familles/velo');
        self::assertStringNotContainsString('name="prefixe"', $velo->corps());
        self::assertStringContainsString('VELO-000005', $velo->corps());
        $nav->post('/stock/familles/velo', ['libelle' => 'Vélo', 'prefixe' => 'BIKE', 'pretable' => '1', 'version' => '1'], true, '/stock/familles/velo');
        self::assertSame('VELO', $this->ligne("SELECT prefixe_code FROM stock_familles WHERE code = 'velo'")['prefixe_code']);

        $nav->get('/stock/referentiels');
        $nav->post('/stock/familles/trottinette/monter', [], true, '/stock/referentiels');
        self::assertSame(['velo', 'trottinette', 'accessoire'], $this->pdo->query('SELECT code FROM stock_familles ORDER BY ordre')->fetchAll(\PDO::FETCH_COLUMN));
        $nav->get('/stock/familles/trottinette');
        $nav->post('/stock/familles/trottinette/desactiver', [], true, '/stock/familles/trottinette');
        self::assertSame(0, (int) $this->ligne("SELECT actif FROM stock_familles WHERE code = 'trottinette'")['actif']);
        self::assertSame(404, $nav->get('/stock/familles/inconnue')->statut());

        $types = $this->pdo->query("SELECT type_evenement FROM journal WHERE entite_type = 'stock.famille' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['creation', 'modification', 'modification', 'modification', 'reordonnancement', 'desactivation'], $types);
    }

    public function testCategories(): void
    {
        $nav = $this->gestionnaire('/stock/familles/velo');
        self::assertSame(422, $nav->post('/stock/familles/velo/categories', ['libelle' => 'Cargo'], true, '/stock/familles/velo')->statut(), 'doublon');
        self::assertSame(303, $nav->post('/stock/familles/velo/categories', ['libelle' => 'Longtail'], true, '/stock/familles/velo')->statut());
        $id = $this->nombre("SELECT id FROM stock_categories WHERE code = 'longtail'");
        self::assertSame(120, $this->nombre('SELECT ordre FROM stock_categories WHERE id = ?', [$id]));

        $nav->post('/stock/familles/velo/categories/'.$id.'/monter', [], true, '/stock/familles/velo');
        self::assertSame(['tandem', 'longtail', 'autre'], \array_slice($this->pdo->query("SELECT c.code FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = 'velo' ORDER BY c.ordre")->fetchAll(\PDO::FETCH_COLUMN), -3));

        $nav->get('/stock/familles/velo/categories/'.$id);
        self::assertSame(303, $nav->post('/stock/familles/velo/categories/'.$id, ['libelle' => 'Biporteur', 'version' => '1'], true, '/stock/familles/velo/categories/'.$id)->statut());
        $nav->post('/stock/familles/velo/categories/'.$id.'/desactiver', [], true, '/stock/familles/velo/categories/'.$id);
        self::assertSame(['Biporteur', 0], [$this->ligne('SELECT libelle FROM stock_categories WHERE id = ?', [$id])['libelle'], (int) $this->ligne('SELECT actif FROM stock_categories WHERE id = ?', [$id])['actif']]);

        $accessoire = $this->nombre("SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = 'accessoire' AND c.code = 'casque'");
        self::assertSame(404, $nav->get('/stock/familles/velo/categories/'.$accessoire)->statut(), 'catégorie d\'une autre famille');

        self::assertSame(303, $nav->post('/stock/familles/velo/categories/'.$id.'/supprimer', [], true, '/stock/familles/velo/categories/'.$id)->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_categories WHERE id = ?', [$id]));
        self::assertSame(['creation', 'reordonnancement', 'modification', 'desactivation', 'suppression'], $this->pdo->query("SELECT type_evenement FROM journal WHERE entite_type = 'stock.categorie' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN));
        self::assertStringContainsString('Gaelle — Suppression définitive · Catégorie velo/longtail', self::texte($this->journalAdmin()));
    }

    private function journalAdmin(): string
    {
        $admin = $this->navigateur(ip: '192.0.2.72');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);

        return $admin->get('/admin/journal?entite=stock.categorie')->corps();
    }

    public function testLieux(): void
    {
        $nav = $this->gestionnaire('/stock/lieux/nouveau');
        self::assertStringContainsString('Aucun lieu pour l', html_entity_decode($nav->get('/stock/lieux')->corps()));
        $atelier = $this->valeurId('stock.type_lieu', 'atelier');
        $benevole = $this->valeurId('stock.type_lieu', 'chez_benevole');

        $refus = $nav->post('/stock/lieux', ['nom' => 'Atelier', 'type' => (string) $this->valeurId('stock.etat', 'bon')], true, '/stock/lieux/nouveau');
        self::assertSame(422, $refus->statut(), 'valeur d\'une autre liste');
        self::assertStringContainsString('Choisissez un type de lieu', $refus->corps());

        self::assertSame(303, $nav->post('/stock/lieux', ['nom' => 'Atelier du Coquillat', 'type' => (string) $atelier, 'adresse' => "12 rue X\n33850 Léognan"], true, '/stock/lieux/nouveau')->statut());
        self::assertSame(422, $nav->post('/stock/lieux', ['nom' => 'Atelier du Coquillat', 'type' => (string) $atelier], true, '/stock/lieux/nouveau')->statut(), 'nom unique');
        $id = $this->nombre("SELECT id FROM stock_lieux WHERE nom = 'Atelier du Coquillat'");
        self::assertStringContainsString('Atelier · 12 rue X', self::texte($nav->get('/stock/lieux')->corps()));

        $nav->get('/stock/lieux/'.$id);
        self::assertSame(303, $nav->post('/stock/lieux/'.$id, ['nom' => 'Garage de Marc', 'type' => (string) $benevole, 'adresse' => '3 allée Y', 'commentaire' => 'Clé chez Marc', 'version' => '1'], true, '/stock/lieux/'.$id)->statut());
        self::assertSame(409, $nav->post('/stock/lieux/'.$id, ['nom' => 'Garage', 'type' => (string) $benevole, 'version' => '1'], true, '/stock/lieux/'.$id)->statut());

        $journal = $this->ligne("SELECT ancienne_valeur, nouvelle_valeur, contexte FROM journal WHERE entite_type = 'stock.lieu' AND champ = 'adresse'");
        self::assertSame([null, null], [$journal['ancienne_valeur'], $journal['nouvelle_valeur']], 'adresse d\'une personne : valeur non conservée');
        self::assertSame(['Atelier', 'Chez un bénévole'], array_values($this->ligne("SELECT ancienne_valeur, nouvelle_valeur FROM journal WHERE entite_type = 'stock.lieu' AND champ = 'type'")));
        self::assertStringNotContainsString('3 allée Y', implode(' ', $this->pdo->query('SELECT CONCAT_WS(" ", entite_code, ancienne_valeur, nouvelle_valeur, contexte) FROM journal')->fetchAll(\PDO::FETCH_COLUMN)));

        $nav->post('/stock/lieux/'.$id.'/desactiver', [], true, '/stock/lieux/'.$id);
        self::assertSame(0, (int) $this->ligne('SELECT actif FROM stock_lieux WHERE id = ?', [$id])['actif']);
        self::assertSame(303, $nav->post('/stock/lieux/'.$id.'/supprimer', [], true, '/stock/lieux/'.$id)->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_lieux'));
        self::assertSame(['creation', 'modification', 'modification', 'modification', 'modification', 'desactivation', 'suppression'], $this->pdo->query("SELECT type_evenement FROM journal WHERE entite_type = 'stock.lieu' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN));
    }
}
