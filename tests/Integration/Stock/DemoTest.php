<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Stock;

/**
 * ACCEPTANCE_TESTS phase 20 — mode démonstration (SPECIFICATION.md §22.5) :
 * chargement sur une base sans donnée réelle (jeu complet et cohérent, quatre
 * comptes aux mots de passe montrés une fois), bannière, puis données réelles
 * mêlées ; la suppression est refusée tant qu'une fiche réelle est liée à la
 * démo, et ne supprime ensuite que les lignes `is_demo = 1` (et ce que les
 * comptes de démo ont créé) : toutes les données réelles restent identiques.
 */
final class DemoTest extends StockInstalle
{
    /** Empreinte des données réelles : chaque ligne `is_demo = 0` des tables métier. */
    private function empreinteReelle(): string
    {
        $empreinte = [];
        foreach (['tiers', 'stock_objets', 'stock_mouvements_objets', 'stock_articles', 'stock_mouvements_articles', 'stock_prets', 'stock_interventions', 'stock_regroupements', 'fichiers', 'photos'] as $table) {
            $empreinte[$table] = $this->pdo->query("SELECT * FROM `{$table}` WHERE is_demo = 0 ORDER BY id")->fetchAll(\PDO::FETCH_ASSOC);
        }
        $empreinte['quantites'] = $this->pdo->query('SELECT q.* FROM stock_articles_quantites q JOIN stock_articles a ON a.id = q.article_id WHERE a.is_demo = 0 ORDER BY q.article_id, q.lieu_id')->fetchAll(\PDO::FETCH_ASSOC);
        $empreinte['comptes'] = $this->pdo->query('SELECT * FROM utilisateurs WHERE is_demo = 0 ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($empreinte['comptes'] as &$compte) {
            unset($compte['derniere_connexion_le']);
        }

        return md5((string) json_encode($empreinte));
    }

    public function testChargementPuisSuppressionSansToucherAuReel(): void
    {
        $admin = $this->navigateur(ip: '192.0.2.201');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $page = $admin->get('/admin/demo');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('action="/admin/demo/charger"', $page->corps());

        // Chargement : comptes aux mots de passe aléatoires, montrés une seule fois.
        $charge = $admin->post('/admin/demo/charger', [], true, '/admin/demo');
        self::assertSame(200, $charge->statut(), self::texte($charge->corps()));
        self::assertSame('no-store', $charge->entete('Cache-Control'));
        preg_match_all('#<code>(demo-[a-z]+)</code></td><td><code>([a-z2-9]{4}-[a-z2-9]{4}-[a-z2-9]{4})</code>#', $charge->corps(), $comptes, PREG_SET_ORDER);
        self::assertCount(4, $comptes);
        $motsDePasse = array_column($comptes, 2, 1);
        self::assertSame(['demo-lecteur', 'demo-contributeur', 'demo-gestionnaire', 'demo-admin'], array_keys($motsDePasse));
        self::assertStringNotContainsString($motsDePasse['demo-admin'], $admin->get('/admin/demo')->corps(), 'affichés une seule fois');
        self::assertSame(4, $this->nombre('SELECT COUNT(*) FROM utilisateurs WHERE is_demo = 1 AND actif = 1'));

        // Jeu complet, tout marqué.
        foreach ([
            'SELECT COUNT(*) FROM stock_objets WHERE is_demo = 1' => 35, 'SELECT COUNT(*) FROM stock_articles WHERE is_demo = 1' => 16,
            'SELECT COUNT(*) FROM stock_lieux WHERE is_demo = 1' => 6, 'SELECT COUNT(*) FROM tiers WHERE is_demo = 1' => 10,
            'SELECT COUNT(*) FROM stock_regroupements WHERE is_demo = 1' => 2, 'SELECT COUNT(*) FROM stock_prets WHERE is_demo = 1' => 5,
        ] as $sql => $attendu) {
            self::assertSame($attendu, $this->nombre($sql), $sql);
        }
        foreach (['tiers', 'stock_lieux', 'stock_objets', 'stock_mouvements_objets', 'stock_articles', 'stock_mouvements_articles', 'stock_prets', 'stock_interventions', 'stock_regroupements', 'photos', 'fichiers'] as $table) {
            self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM `{$table}` WHERE is_demo = 0"), $table.' : rien de réel après le chargement');
        }
        self::assertGreaterThan(10, $this->nombre('SELECT COUNT(*) FROM photos'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM journal WHERE is_demo = 0 AND utilisateur_id IN (SELECT id FROM utilisateurs WHERE is_demo = 1)'), 'journal des comptes de démo marqué dès l\'insertion');
        $disponibilites = $this->pdo->query("SELECT designation, disponibilite_cache FROM stock_objets WHERE designation IN ('VAE O2feel blanc', 'Vélo pliant Brompton', 'Vélo de route Lapierre', 'Vélo de ville Motobécane vintage', 'Vélo d''Ahmed', 'Vélo de ville Elops révisé', 'Biporteur familial')")->fetchAll(\PDO::FETCH_KEY_PAIR);
        ksort($disponibilites);
        self::assertSame([
            'Biporteur familial' => 'prete', 'VAE O2feel blanc' => 'prete', 'Vélo d\'Ahmed' => 'confie_a_recuperer', 'Vélo de route Lapierre' => 'en_intervention', 'Vélo de ville Elops révisé' => 'disponible',
            'Vélo de ville Motobécane vintage' => 'sorti', 'Vélo pliant Brompton' => 'reserve',
        ], $disponibilites);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_prets WHERE statut = \'en_cours\' AND date_retour_prevue < CURRENT_DATE'), 'un prêt en retard');
        self::assertSame(3, $this->nombre('SELECT COUNT(*) FROM stock_interventions_articles'), 'pièces consommées par une intervention');
        self::assertStringContainsString('Mode démonstration', $admin->get('/')->corps());
        self::assertSame(409, $admin->post('/admin/demo/charger', [], true, '/admin/demo')->statut(), 'déjà chargée');

        // Les comptes de démo fonctionnent ; ce qu'ils créent est de la démo.
        $demo = $this->navigateur(ip: '192.0.2.202');
        self::assertSame(303, $demo->connecter('demo-contributeur', $motsDePasse['demo-contributeur'])->statut());
        $velo = $this->nombre("SELECT id FROM stock_familles WHERE code = 'velo'");
        $ville = $this->nombre("SELECT id FROM stock_categories WHERE famille_id = ? AND code = 'ville'", [$velo]);
        $lieuDemo = $this->nombre('SELECT MIN(id) FROM stock_lieux WHERE is_demo = 1');
        $saisie = static fn (string $designation, int $lieu): array => [
            'famille' => 'velo', 'categorie' => (string) $ville, 'designation' => $designation, 'etat' => '', 'destination' => '', 'lieu' => (string) $lieu,
            'date_entree' => date('Y-m-d'), 'mode_entree' => '', 'commentaire' => '',
        ];
        $base = fn (array $s): array => ['etat' => (string) $this->valeurId('stock.etat', 'bon'), 'destination' => (string) $this->valeurId('stock.destination', 'pret'), 'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don')] + $s;
        $demo->get('/objets/nouveau?famille=velo');
        self::assertSame(303, $demo->post('/objets', $base($saisie('Vélo saisi par un compte démo', $lieuDemo)), true, '/objets/nouveau?famille=velo')->statut());

        // Données réelles mêlées : un lieu, une personne, un objet, une pièce.
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Vraie cave', $this->valeurId('stock.type_lieu', 'local')]);
        $lieuReel = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, cree_par, cree_le) VALUES ('personne', 'Réel', 'Bernard', 1, UTC_TIMESTAMP())");
        $admin->get('/objets/nouveau?famille=velo');
        $reponse = $admin->post('/objets', $base($saisie('Vrai vélo de l\'association', $lieuDemo)), true, '/objets/nouveau?famille=velo');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $codeReel = substr((string) $reponse->entete('Location'), \strlen('/objets/'));
        $admin->get('/articles/nouveau');
        self::assertSame(303, $admin->post('/articles', ['designation' => 'Vraie chambre à air', 'categorie' => (string) $this->valeurId('stock.categorie_article', 'chambres_a_air'),
            'unite' => (string) $this->valeurId('stock.unite', 'piece'), 'etat' => 'neuf', 'quantite_initiale' => '3', 'lieu_initial' => (string) $lieuReel], true, '/articles/nouveau')->statut());
        self::assertSame(409, $admin->post('/admin/demo/charger', [], true, '/admin/demo')->statut());

        // Un objet réel est rangé dans un lieu de démo : suppression refusée, avec l'explication.
        $page = $admin->get('/admin/demo');
        self::assertStringContainsString('1 objet(s) réel(s) rangé(s) dans un lieu de démonstration', self::texte($page->corps()));
        self::assertStringNotContainsString('action="/admin/demo/supprimer"', $page->corps());
        self::assertSame(409, $admin->post('/admin/demo/supprimer', ['confirmer' => '1'], true, '/admin/demo')->statut());
        $version = $this->nombre('SELECT version FROM stock_objets WHERE code = ?', [$codeReel]);
        $admin->get('/objets/'.$codeReel.'/deplacer');
        self::assertSame(303, $admin->post('/objets/'.$codeReel.'/deplacer', ['lieu' => (string) $lieuReel, 'version' => (string) $version], true, '/objets/'.$codeReel.'/deplacer')->statut());
        $page = $admin->get('/admin/demo');
        self::assertStringContainsString('action="/admin/demo/supprimer"', $page->corps(), self::texte($page->corps()));

        // Un compte de démo ne supprime pas la démo ; la confirmation est exigée.
        $demoAdmin = $this->navigateur(ip: '192.0.2.203');
        $demoAdmin->connecter('demo-admin', $motsDePasse['demo-admin']);
        $demoAdmin->get('/admin/demo');
        self::assertSame(403, $demoAdmin->post('/admin/demo/supprimer', ['confirmer' => '1'], true, '/admin/demo')->statut());
        self::assertSame(422, $admin->post('/admin/demo/supprimer', [], true, '/admin/demo')->statut());

        // Suppression.
        $avant = $this->empreinteReelle();
        $journal = $this->nombre('SELECT COUNT(*) FROM journal');
        $fichiers = $this->pdo->query('SELECT chemin FROM fichiers WHERE is_demo = 1')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertNotEmpty($fichiers);
        self::assertFileExists($this->racine->chemin.'/var/uploads/'.$fichiers[0]);
        $suppression = $admin->post('/admin/demo/supprimer', ['confirmer' => '1'], true, '/admin/demo');
        self::assertSame(303, $suppression->statut(), self::texte($suppression->corps()));

        self::assertSame($avant, $this->empreinteReelle(), 'aucune donnée réelle modifiée');
        // Le lieu de démo cité par l'historique du vrai vélo est gardé, désactivé ; les autres disparaissent.
        self::assertEquals([['Atelier du Bourg (démo)', 0]], $this->pdo->query('SELECT nom, actif FROM stock_lieux WHERE id <> '.$lieuReel)->fetchAll(\PDO::FETCH_NUM));
        foreach (['tiers', 'stock_lieux', 'stock_objets', 'stock_mouvements_objets', 'stock_articles', 'stock_mouvements_articles', 'stock_prets', 'stock_interventions', 'stock_regroupements', 'stock_inventaires', 'photos', 'fichiers'] as $table) {
            self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM `{$table}` WHERE is_demo = 1"), $table);
        }
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM stock_objets WHERE designation = 'Vélo saisi par un compte démo'"), 'créé par un compte de démo : supprimé');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_objets WHERE code = ?', [$codeReel]));
        self::assertSame(4, $this->nombre('SELECT COUNT(*) FROM utilisateurs WHERE is_demo = 1 AND actif = 0 AND anonymise_le IS NOT NULL'), 'comptes de démo anonymisés');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM sessions WHERE utilisateur_id IN (SELECT id FROM utilisateurs WHERE is_demo = 1)'));
        self::assertGreaterThan($journal, $this->nombre('SELECT COUNT(*) FROM journal'), 'journal conservé (et complété)');
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'demo' AND type_evenement = 'suppression'"));
        foreach ($fichiers as $chemin) {
            self::assertFileDoesNotExist($this->racine->chemin.'/var/uploads/'.$chemin);
        }
        self::assertSame((int) substr($codeReel, -6) + 1, $this->nombre("SELECT prochain_numero FROM stock_familles WHERE code = 'velo'"), 'numérotation reprise après le dernier objet réel');
        self::assertSame(1, $this->nombre("SELECT prochain_numero FROM stock_familles WHERE code = 'accessoire'"));
        self::assertStringNotContainsString('Mode démonstration', $admin->get('/')->corps());
        self::assertSame(200, $admin->get('/objets/'.$codeReel)->statut());
        self::assertSame(302, $demo->get('/objets')->statut(), 'session du compte de démo fermée');

        // Données réelles présentes : plus de chargement possible.
        self::assertStringContainsString('ne peut pas être chargée', self::texte($admin->get('/admin/demo')->corps()));
        self::assertSame(409, $admin->post('/admin/demo/charger', [], true, '/admin/demo')->statut());
    }

    public function testReserveeALAdministrateur(): void
    {
        $this->creerCompte('gaston', \Blobora\Core\Domain\Securite\Role::Gestionnaire);
        $gestionnaire = $this->navigateur(ip: '192.0.2.204');
        $gestionnaire->connecter('gaston', self::MOT_DE_PASSE);
        self::assertSame(403, $gestionnaire->get('/admin/demo')->statut());
        self::assertSame(403, $gestionnaire->post('/admin/demo/charger', [], true, '/')->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_objets'));
    }
}
