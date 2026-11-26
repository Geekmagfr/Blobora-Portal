<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Tests\Support\Images;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 29 (ADR 0027) — ajout rapide : aucun champ
 * obligatoire, valeurs par défaut honnêtes, fiches « à compléter », plusieurs
 * photos d'un coup, galerie ; seule exception : l'objet confié et son propriétaire.
 */
final class AjoutRapideTest extends StockInstalle
{
    private int $atelier;

    private int $garage;

    private string $sources;

    protected function setUp(): void
    {
        parent::setUp();
        $insertion = $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)');
        $insertion->execute(['Garage', $this->valeurId('stock.type_lieu', 'garage')]);
        $this->garage = (int) $this->pdo->lastInsertId();
        $insertion->execute(['Atelier du Bourg', $this->valeurId('stock.type_lieu', 'atelier')]);
        $this->atelier = (int) $this->pdo->lastInsertId();
        $this->sources = $this->racine->chemin.'/sources';
        mkdir($this->sources);
    }

    private function benevole(): Navigateur
    {
        $this->creerCompte('bernard', Role::Benevole);
        $nav = $this->navigateur(ip: '192.0.2.150');
        $nav->connecter('bernard', self::MOT_DE_PASSE);

        return $nav;
    }

    public function testUnObjetSansRienSaisirPrendDesValeursParDefautHonnetes(): void
    {
        $nav = $this->benevole();
        // Sans famille demandée : la première (Vélo), choix du type en puces, valeurs déjà remplies.
        $formulaire = $nav->get('/objets/nouveau');
        self::assertSame(200, $formulaire->statut());
        $html = $formulaire->corps();
        self::assertStringContainsString('<a class="puce puce--lien" href="/objets/nouveau?famille=velo" aria-current="page">', $html);
        self::assertStringContainsString('<input type="radio" name="categorie"', $html);
        self::assertMatchesRegularExpression('#<option value="'.$this->atelier.'" selected>Atelier du Bourg</option>#', $html, 'premier atelier proposé');
        self::assertMatchesRegularExpression('#<option value="'.$this->valeurId('stock.etat', 'a_verifier').'" selected>À vérifier</option>#', $html);
        self::assertStringContainsString('<details class="carte plus-de-details">', $html, 'détails repliés à la création');
        self::assertStringNotContainsString(' required', (string) preg_replace('#<input type="hidden"[^>]*>#', '', (string) preg_replace('#name="nouveau_lieu"[^>]*>#', '', $html)), 'aucun champ obligatoire');

        $reponse = $nav->post('/objets', ['famille' => 'velo'], true, '/objets/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $objet = $this->ligne("SELECT o.designation, o.a_completer, o.lieu_id, o.date_entree, c.code AS categorie, e.code AS etat, d.code AS destination, m.code AS mode
            FROM stock_objets o JOIN stock_categories c ON c.id = o.categorie_id JOIN listes_valeurs e ON e.id = o.etat_id
            JOIN listes_valeurs d ON d.id = o.destination_id JOIN listes_valeurs m ON m.id = o.mode_entree_id WHERE o.code = 'VELO-000001'");
        self::assertSame(['Vélo à décrire', 1, $this->atelier, (new \DateTimeImmutable('today'))->format('Y-m-d'), 'autre', 'a_verifier', 'indeterminee', 'don'],
            [$objet['designation'], (int) $objet['a_completer'], (int) $objet['lieu_id'], $objet['date_entree'], $objet['categorie'], $objet['etat'], $objet['destination'], $objet['mode']]);

        // Désignation construite ; lieu suivant = celui du dernier objet de ce bénévole ; « ajouter un autre ».
        $nav->get('/objets/nouveau?famille=velo');
        $deuxieme = $nav->post('/objets', ['famille' => 'velo', 'categorie' => (string) $this->nombre("SELECT id FROM stock_categories WHERE code = 'vtt'"),
            'marque' => 'Rockrider', 'couleur' => 'noir', 'lieu' => (string) $this->garage, 'etat' => (string) $this->valeurId('stock.etat', 'bon'), 'suite' => 'autre'], true, '/objets/nouveau?famille=velo');
        self::assertSame('/objets/nouveau?famille=velo', $deuxieme->entete('Location'));
        self::assertSame(['Vélo VTT Rockrider noir', 0], [$this->ligne("SELECT designation FROM stock_objets WHERE code = 'VELO-000002'")['designation'],
            $this->nombre("SELECT a_completer FROM stock_objets WHERE code = 'VELO-000002'")], 'catégorie et état choisis : rien à compléter');
        $suivant = $nav->get('/objets/nouveau?famille=velo')->corps();
        self::assertStringContainsString('VELO-000002 enregistré. Au suivant !', html_entity_decode($suivant));
        self::assertMatchesRegularExpression('#<option value="'.$this->garage.'" selected>Garage</option>#', $suivant, 'lieu du dernier objet');

        // « À compléter » : accueil, filtre de la liste, bandeau de la fiche ; une correction le retire.
        self::assertStringContainsString('À compléter 1 objet(s) ajouté(s) rapidement', self::texte($nav->get('/')->corps()));
        $liste = self::texte($nav->get('/objets?a_completer=1')->corps());
        self::assertStringContainsString('VELO-000001', $liste);
        self::assertStringNotContainsString('VELO-000002', $liste);
        self::assertStringContainsString('Fiche ajoutée rapidement', self::texte($nav->get('/objets/VELO-000001')->corps()));
        $edition = $nav->get('/objets/VELO-000001/modifier')->corps();
        self::assertStringContainsString('<details class="carte plus-de-details" open>', $edition, 'tout est déplié en correction');
        $saisie = ['categorie' => (string) $this->nombre("SELECT id FROM stock_categories WHERE code = 'ville'"), 'designation' => '', 'marque' => 'Peugeot', 'couleur' => 'bleu',
            'etat' => (string) $this->valeurId('stock.etat', 'a_verifier'), 'destination' => (string) $this->valeurId('stock.destination', 'vente'), 'lieu' => (string) $this->atelier,
            'date_entree' => '2026-11-20', 'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'), 'version' => '1'];
        self::assertSame(303, $nav->post('/objets/VELO-000001', $saisie, true, '/objets/VELO-000001/modifier')->statut());
        self::assertSame(['Vélo ville Peugeot bleu', 1], [$this->ligne("SELECT designation FROM stock_objets WHERE code = 'VELO-000001'")['designation'],
            $this->nombre("SELECT a_completer FROM stock_objets WHERE code = 'VELO-000001'")], 'désignation reconstruite ; encore « À vérifier »');
        $nav->get('/objets/VELO-000001/modifier');
        self::assertSame(303, $nav->post('/objets/VELO-000001', ['etat' => (string) $this->valeurId('stock.etat', 'bon'), 'version' => '2'] + $saisie, true, '/objets/VELO-000001/modifier')->statut());
        self::assertSame(0, $this->nombre("SELECT a_completer FROM stock_objets WHERE code = 'VELO-000001'"));
        self::assertStringNotContainsString('ajouté(s) rapidement', self::texte($nav->get('/')->corps()));
    }

    /** Décision du 26/11/2026 : pas de prêt tant que la fiche n'est pas complétée. */
    public function testUneFicheACompleterNeSePretePas(): void
    {
        $nav = $this->benevole();
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, consentement_le) VALUES ('personne', 'Lemoine', 'Marc', UTC_TIMESTAMP())");
        $marc = (string) $this->pdo->lastInsertId();
        $nav->get('/objets/nouveau?famille=velo');
        self::assertSame(303, $nav->post('/objets', ['famille' => 'velo'], true, '/objets/nouveau?famille=velo')->statut());

        $fiche = $nav->get('/objets/VELO-000001')->corps();
        self::assertStringNotContainsString('href="/prets/nouveau?objet=VELO-000001"', $fiche, 'pas de bouton « Prêter »');
        self::assertStringContainsString('Elle pourra être prêtée une fois complétée.', html_entity_decode($fiche));
        $formulaire = $nav->get('/prets/nouveau')->corps();
        self::assertStringNotContainsString('VELO-000001', $formulaire, 'absent des objets proposés au prêt');

        $jour = new \DateTimeImmutable('today');
        $pret = ['objets' => ['VELO-000001'], 'emprunteur' => $marc, 'date_debut' => $jour->format('Y-m-d'), 'date_retour_prevue' => $jour->modify('+7 days')->format('Y-m-d')];
        $refus = $nav->post('/prets', $pret, true, '/prets/nouveau');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('VELO-000001 : fiche ajoutée rapidement, à compléter avant de la prêter.', self::texte($refus->corps()));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_prets'));

        // Complétée (état vérifié) : le prêt passe.
        $this->pdo->exec("UPDATE stock_objets SET a_completer = 0 WHERE code = 'VELO-000001'");
        self::assertStringContainsString('href="/prets/nouveau?objet=VELO-000001"', $nav->get('/objets/VELO-000001')->corps());
        $nav->get('/prets/nouveau');
        self::assertSame(303, $nav->post('/prets', $pret, true, '/prets/nouveau')->statut());
    }

    public function testUnObjetConfieExigeToujoursSonProprietaire(): void
    {
        $nav = $this->benevole();
        $nav->get('/objets/nouveau?famille=velo');
        $confie = (string) $this->valeurId('stock.mode_entree', 'confie');
        $refus = $nav->post('/objets', ['famille' => 'velo', 'mode_entree' => $confie], true, '/objets/nouveau?famille=velo');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('data-si-confie', $refus->corps());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_objets'));
    }

    public function testPlusieursPhotosDUnCoupEtGalerie(): void
    {
        $nav = $this->benevole();
        $nav->get('/objets/nouveau?famille=velo');
        $reponse = $nav->televerserPlusieurs('/objets', ['famille' => 'velo'], 'photos',
            [Images::jpeg($this->sources, 800, 600), Images::png($this->sources, 400, 400), Images::jpegAvecGps($this->sources, 1200, 900)], '/objets/nouveau?famille=velo');
        self::assertSame('/objets/VELO-000001', $reponse->entete('Location'));
        self::assertSame(3, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'stock.objet'"));

        $fiche = $nav->get('/objets/VELO-000001')->corps();
        self::assertStringContainsString('data-diaporama', $fiche);
        self::assertStringContainsString('<span class="diaporama__compteur" data-diaporama-compteur aria-live="polite">1 / 3</span>', $fiche);
        self::assertSame(3, substr_count($fiche, 'data-diaporama-vignette='));
        self::assertStringContainsString('<dialog class="visionneuse"', $fiche);
        self::assertStringContainsString('<summary>Gérer les photos (3) : principale, ordre, retrait</summary>', $fiche);
        self::assertMatchesRegularExpression('#<script src="/assets/js/galerie\.js\?v=[0-9a-f]{10}" defer></script>#', $fiche);

        // Depuis la fiche aussi, plusieurs à la fois.
        $ajout = $nav->televerserPlusieurs('/objets/VELO-000001/photos', [], 'photos', [Images::jpeg($this->sources, 300, 300), Images::png($this->sources, 200, 200)], '/objets/VELO-000001');
        self::assertSame(303, $ajout->statut());
        self::assertStringContainsString('2 photos ajoutées.', html_entity_decode($nav->get('/objets/VELO-000001')->corps()));
        self::assertSame(5, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'stock.objet'"));
    }

    public function testUnePieceAvecSaDesignationSeulement(): void
    {
        $nav = $this->benevole();
        $formulaire = $nav->get('/articles/nouveau')->corps();
        self::assertStringContainsString('name="quantite_initiale" type="text" inputmode="decimal" value="1"', $formulaire);
        self::assertMatchesRegularExpression('#<option value="'.$this->atelier.'" selected>Atelier du Bourg</option>#', $formulaire);

        $reponse = $nav->post('/articles', ['designation' => 'Chambre à air 26', 'quantite_initiale' => '10', 'lieu_initial' => (string) $this->atelier, 'suite' => 'autre'], true, '/articles/nouveau');
        self::assertSame('/articles/nouveau', $reponse->entete('Location'));
        $article = $this->ligne("SELECT a.designation, a.a_completer, a.etat, c.code AS categorie, u.code AS unite FROM stock_articles a
            JOIN listes_valeurs c ON c.id = a.categorie_id JOIN listes_valeurs u ON u.id = a.unite_id WHERE a.code = 'ART-000001'");
        self::assertSame(['Chambre à air 26', 1, 'neuf', 'autre', 'piece'], [$article['designation'], (int) $article['a_completer'], $article['etat'], $article['categorie'], $article['unite']]);
        self::assertSame('10.00', (string) $this->ligne("SELECT q.quantite FROM stock_articles_quantites q JOIN stock_articles a ON a.id = q.article_id WHERE a.code = 'ART-000001'")['quantite']);

        // Rien du tout : « Pièce à décrire », sans stock ; une catégorie choisie donne son nom.
        $nav->get('/articles/nouveau');
        self::assertSame(303, $nav->post('/articles', ['quantite_initiale' => ''], true, '/articles/nouveau')->statut());
        self::assertSame('Pièce à décrire', $this->ligne("SELECT designation FROM stock_articles WHERE code = 'ART-000002'")['designation']);
        $nav->get('/articles/nouveau');
        self::assertSame(303, $nav->post('/articles', ['categorie' => (string) $this->valeurId('stock.categorie_article', 'freinage'), 'marque' => 'Shimano'], true, '/articles/nouveau')->statut());
        self::assertSame(['Freinage Shimano', 0], [$this->ligne("SELECT designation FROM stock_articles WHERE code = 'ART-000003'")['designation'],
            $this->nombre("SELECT a_completer FROM stock_articles WHERE code = 'ART-000003'")], 'catégorie choisie, désignation construite : rien à compléter');
    }
}
