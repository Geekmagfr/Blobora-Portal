<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Stock;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Kernel\Console\Console;
use Blobora\Core\Kernel\Kernel;
use Blobora\Tests\Support\Navigateur;

/** ACCEPTANCE_TESTS 7.1 à 7.5 — export CSV, tableau de bord, à propos, performances. */
final class ExportTableauDeBordTest extends StockInstalle
{
    private int $atelier;

    protected function setUp(): void
    {
        parent::setUp();
        $insertion = $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)');
        $insertion->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $this->atelier = (int) $this->pdo->lastInsertId();
        $insertion->execute(['Garage', $this->valeurId('stock.type_lieu', 'garage')]);
    }

    private function connecter(string $identifiant, Role $role, string $ip): Navigateur
    {
        $this->creerCompte($identifiant, $role);
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->get('/objets');

        return $nav;
    }

    /** @param array<string, int|string> $remplacements */
    private function creer(Navigateur $nav, array $remplacements = [], string $famille = 'velo', string $categorie = 'ville'): void
    {
        $nav->get('/objets/nouveau?famille='.$famille);
        $reponse = $nav->post('/objets', array_map('strval', $remplacements + [
            'famille' => $famille,
            'categorie' => $this->nombre('SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = ? AND c.code = ?', [$famille, $categorie]),
            'designation' => 'Vélo de ville',
            'marque' => 'Peugeot',
            'etat' => $this->valeurId('stock.etat', 'bon'),
            'destination' => $this->valeurId('stock.destination', 'vente'),
            'lieu' => $this->atelier,
            'date_entree' => '2026-11-02',
            'mode_entree' => $this->valeurId('stock.mode_entree', 'don'),
            'prix_vente_envisage' => '120,5',
            'commentaire' => "Freins changés\nPneus « neufs »",
        ]), true, '/objets/nouveau?famille='.$famille);
        self::assertSame(303, $reponse->statut());
    }

    public function testExportCsvDeLaListeFiltree(): void
    {
        $nav = $this->connecter('bernard', Role::Contributeur, '192.0.2.110');
        $this->creer($nav);
        $this->creer($nav, ['designation' => '=HYPERLINK("http://pirate")', 'etat' => $this->valeurId('stock.etat', 'a_reparer')]);
        $this->creer($nav, ['designation' => 'Casque'], 'accessoire', 'casque');
        self::assertStringContainsString('href="/objets/export?famille=velo"', $nav->get('/objets?famille=velo')->corps());

        $reponse = $nav->get('/objets/export?famille=velo');
        self::assertSame(200, $reponse->statut());
        self::assertSame('text/csv; charset=utf-8', $reponse->entete('Content-Type'));
        self::assertMatchesRegularExpression('/^attachment; filename="stock-\d{4}-\d{2}-\d{2}\.csv"$/', (string) $reponse->entete('Content-Disposition'));
        $corps = $reponse->corps();
        self::assertStringStartsWith("\u{FEFF}Code;Famille;Catégorie;Désignation;Marque;Modèle;Couleur;Taille;Numéro de série;Numéro de marquage;État;Destination prévue;Disponibilité;Détention;Lieu;Date d'entrée;Mode d'entrée;Prix de vente envisagé;Commentaire;Créé le;Modifié le;Type de sortie;Date de sortie;Prix de vente (€);Taille de roues;Nombre de vitesses;", $corps, 'champs personnalisés après le noyau');
        $lignes = explode("\r\n", trim(substr($corps, 3)));
        self::assertCount(3, $lignes, 'en-tête + 2 vélos (filtre famille appliqué)');
        self::assertStringStartsWith('VELO-000002;Vélo;Ville;"\'=HYPERLINK(""http://pirate"")";Peugeot;;;;;;À réparer;Vente;Disponible;Association;Atelier;2026-11-02;Don;"120,50";', $lignes[1], 'formule neutralisée');
        self::assertStringContainsString(";\"Freins changés\nPneus « neufs »\";", $lignes[2]);
        self::assertMatchesRegularExpression('/;\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z;\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z;;;(;*)$/', $lignes[2], 'horodatages ISO, colonnes de sortie et champs personnalisés vides');
        self::assertSame(1, substr_count($nav->get('/objets/export?etat='.$this->valeurId('stock.etat', 'a_reparer'))->corps(), 'VELO-'), 'filtre d\'état');
        self::assertSame(1, substr_count($nav->get('/objets/export?q=casque')->corps(), "\r\nACC-"), 'recherche appliquée');

        // Séparateur réglé par l'administrateur.
        $admin = $this->navigateur(ip: '192.0.2.111');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/parametres/exports');
        self::assertSame(303, $admin->post('/admin/parametres/exports', ['separateur_csv' => 'virgule'], true, '/admin/parametres/exports')->statut());
        self::assertStringStartsWith("\u{FEFF}Code,Famille,", $nav->get('/objets/export')->corps());
        self::assertStringContainsString(',120.50,', $nav->get('/objets/export')->corps(), 'point décimal avec la virgule comme séparateur');
        self::assertSame(422, $admin->post('/admin/parametres/exports', ['separateur_csv' => '|'], true, '/admin/parametres/exports')->statut());

        $lecteur = $this->connecter('lucie', Role::Lecteur, '192.0.2.112');
        self::assertSame(403, $lecteur->get('/objets/export')->statut());
        self::assertStringNotContainsString('/objets/export', $lecteur->get('/objets')->corps());
    }

    public function testTableauDeBord(): void
    {
        $nav = $this->connecter('bernard', Role::Contributeur, '192.0.2.120');
        self::assertStringContainsString('Aucun objet enregistré pour l', html_entity_decode($nav->get('/')->corps()));
        $this->creer($nav);
        $this->creer($nav, ['designation' => 'Biporteur'], 'velo', 'cargo');
        $this->creer($nav, ['designation' => 'Casque'], 'accessoire', 'casque');
        $nav->get('/objets/VELO-000001/deplacer');
        $nav->post('/objets/VELO-000001/deplacer', ['lieu' => (string) $this->nombre("SELECT id FROM stock_lieux WHERE nom = 'Garage'"), 'version' => '1'], true, '/objets/VELO-000001/deplacer');

        $texte = self::texte($nav->get('/espaces/stock')->corps());
        self::assertStringContainsString('Le stock 2 Vélo Disponible : 2 1 Accessoire Disponible : 1', $texte);
        self::assertStringContainsString('Dernières entrées ACC-000001 Casque', $texte);
        self::assertStringContainsString('Derniers déplacements VELO-000001 Vélo de ville', $texte);
        self::assertStringContainsString('Atelier → Garage', $texte);
        self::assertStringContainsString('Stock et atelier 2 Vélo disponible(s) 1 Accessoire disponible(s) 0 prêt(s) en cours 0 à l\'atelier', self::texte($nav->get('/')->corps()), 'tuile de l\'accueil');

        // Lecteur : il consulte le stock, il voit donc les widgets ; module désactivé : plus rien.
        $lecteur = $this->connecter('lucie', Role::Lecteur, '192.0.2.121');
        self::assertStringContainsString('Le stock', $lecteur->get('/espaces/stock')->corps());
        self::assertStringNotContainsString('prêt(s) en cours', self::texte($lecteur->get('/')->corps()), 'pas de compte des prêts sans droit sur les prêts');
        $this->pdo->exec("UPDATE parametres SET valeur = '[]' WHERE cle = 'modules.actifs'");
        $accueil = $lecteur->get('/');
        self::assertSame(200, $accueil->statut());
        self::assertStringNotContainsString('Stock et atelier', $accueil->corps());
        self::assertSame(404, $lecteur->get('/espaces/stock')->statut());
        self::assertStringContainsString('Aucun module n', html_entity_decode($accueil->corps()));
    }

    public function testWidgetEnErreurNEmpechePasLAccueil(): void
    {
        $nav = $this->connecter('bernard', Role::Contributeur, '192.0.2.125');
        $this->pdo->exec('RENAME TABLE stock_mouvements_objets TO stock_mouvements_objets_cache');
        try {
            $accueil = $nav->get('/espaces/stock');
            self::assertSame(200, $accueil->statut());
            self::assertStringContainsString('Ces informations sont momentanément indisponibles.', $accueil->corps());
            self::assertStringContainsString('Le stock', $accueil->corps(), 'les autres widgets restent');
            self::assertSame(200, $nav->get('/')->statut(), 'l\'accueil du portail reste disponible');
        } finally {
            $this->pdo->exec('RENAME TABLE stock_mouvements_objets_cache TO stock_mouvements_objets');
        }
    }

    public function testAPropos(): void
    {
        $anonyme = $this->navigateur(ip: '192.0.2.130');
        self::assertSame(302, $anonyme->get('/a-propos')->statut(), 'connexion exigée');
        $nav = $this->connecter('lucie', Role::Lecteur, '192.0.2.131');
        self::assertStringContainsString('href="/a-propos"', $nav->get('/')->corps(), 'lien en pied de page');
        $texte = self::texte($nav->get('/a-propos')->corps());
        foreach (['Blobora '.Kernel::VERSION, 'Stock '.(new \Blobora\Modules\Stock\Module())->version(), 'Eric Fourchon', 'AGPL-3.0-or-later', 'https://github.com/Geekmagfr/Blobora-Portal', 'Léognan en transition', 'Un noyau. Des modules. Une infinité de formes.', 'Le seul blob qu\'il contient est libre.'] as $attendu) {
            self::assertStringContainsString($attendu, $texte);
        }
        $manifeste = file_get_contents(dirname(__DIR__, 3).'/src/Core/noyau.json');
        self::assertIsString($manifeste);
        $noyau = json_decode($manifeste, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($noyau);
        self::assertSame($noyau['version'], Kernel::VERSION, 'la version du noyau concorde avec son manifeste');
        $corps = $nav->get('/a-propos')->corps();
        self::assertMatchesRegularExpression('#<img src="/assets/img/blobora-logo\.svg\?v=[0-9a-f]+" alt="Blobora"#', $corps, 'logo de Blobora (phase 46)');
        self::assertStringContainsString('/blob/main/TRADEMARKS.md', $corps, 'lien vers la charte du nom et du logo');
        $journal = $nav->get('/a-propos/changelog');
        self::assertSame(200, $journal->statut());
        self::assertStringContainsString('Phase 7', $journal->corps());
    }

    public function testListeRapideAvecCinqMilleObjets(): void
    {
        $sortie = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        // Le portail de test est déclaré en production à l'installation : objets de test permis en développement.
        $developpement = new Navigateur($this->racine->chemin, $this->modulesInstalles(), '192.0.2.139', ['PORTAIL_ENVIRONNEMENT' => 'developpement']);
        $console = new Console($developpement->kernel(), $sortie, $sortie);
        self::assertSame(0, $console->executer(['stock:fixtures-objets', '5000']));
        self::assertSame(5000, $this->nombre('SELECT COUNT(*) FROM stock_objets'));
        self::assertSame(5000, $this->nombre('SELECT COUNT(DISTINCT code) FROM stock_objets'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_objets WHERE is_demo = 1'));

        $nav = $this->connecter('lucie', Role::Lecteur, '192.0.2.140');
        $etat = $this->valeurId('stock.etat', 'bon');
        $nav->get('/objets?etat='.$etat);
        $duree = PHP_FLOAT_MAX;
        for ($i = 0; $i < 3; ++$i) {
            $debut = microtime(true);
            $reponse = $nav->get('/objets?etat='.$etat.'&q=peugeot');
            $duree = min($duree, microtime(true) - $debut);
            self::assertSame(200, $reponse->statut());
        }
        self::assertLessThan(0.5, $duree, sprintf('liste filtrée en %.0f ms', $duree * 1000));
    }

    public function testCommandesDesModulesEtGardeFouProduction(): void
    {
        $sortie = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        (new Console($this->navigateur()->kernel(), $sortie, $sortie))->executer(['aide']);
        rewind($sortie);
        self::assertStringContainsString('stock:fixtures-objets', (string) stream_get_contents($sortie));

        $prod = new Navigateur($this->racine->chemin, $this->modulesInstalles(), '192.0.2.150', ['PORTAIL_APP_ENV' => 'prod']);
        $sortie = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        self::assertSame(1, (new Console($prod->kernel(), $sortie, $sortie))->executer(['stock:fixtures-objets', '10']));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_objets'));

        // Une recette tourne en mode « prod » : c'est l'environnement du portail qui compte (ADR 0043).
        $recette = new Navigateur($this->racine->chemin, $this->modulesInstalles(), '192.0.2.151', ['PORTAIL_APP_ENV' => 'prod', 'PORTAIL_ENVIRONNEMENT' => 'recette']);
        self::assertSame(0, (new Console($recette->kernel(), $sortie, $sortie))->executer(['stock:fixtures-objets', '10']));
        self::assertSame(10, $this->nombre('SELECT COUNT(*) FROM stock_objets'));
    }
}
