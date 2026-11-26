<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\LimitesEnvoi;
use PortailAsso\Tests\Support\Images;
use PortailAsso\Tests\Support\Navigateur;

/**
 * Retours du 20/11/2026 sur le VPS : premier lieu créé depuis la fiche, photos
 * prises (ou choisies) dès la création, envoi trop lourd expliqué.
 */
final class CreationObjetTest extends StockInstalle
{
    private string $sources;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sources = $this->racine->chemin.'/sources';
        mkdir($this->sources);
    }

    private function benevole(string $ip = '192.0.2.100'): Navigateur
    {
        if (0 === $this->nombre("SELECT COUNT(*) FROM utilisateurs WHERE identifiant = 'bernard'")) {
            $this->creerCompte('bernard', Role::Benevole);
        }
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter('bernard', self::MOT_DE_PASSE);
        $nav->get('/objets/nouveau?famille=velo');

        return $nav;
    }

    /**
     * @param array<string, int|string> $remplacements
     *
     * @return array<string, string>
     */
    private function saisie(array $remplacements = []): array
    {
        return array_map('strval', $remplacements + [
            'famille' => 'velo',
            'categorie' => $this->nombre("SELECT id FROM stock_categories WHERE code = 'ville'"),
            'designation' => 'Vélo de ville',
            'etat' => $this->valeurId('stock.etat', 'bon'),
            'destination' => $this->valeurId('stock.destination', 'vente'),
            'date_entree' => '2026-11-20',
            'mode_entree' => $this->valeurId('stock.mode_entree', 'don'),
        ]);
    }

    public function testPremierLieuCreeDepuisLaFiche(): void
    {
        $nav = $this->benevole();
        $formulaire = $nav->get('/objets/nouveau?famille=velo');
        self::assertStringNotContainsString('name="lieu"', $formulaire->corps(), 'aucun lieu : pas de liste vide');
        self::assertStringContainsString('<details class="carte nouveau-lieu" id="nouveau-lieu" open>', $formulaire->corps());
        self::assertStringContainsString('name="nouveau_lieu"', $formulaire->corps());

        $vide = $nav->post('/objets', $this->saisie(), true, '/objets/nouveau?famille=velo');
        self::assertSame(422, $vide->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_lieux'));

        $reponse = $nav->post('/objets', $this->saisie(['nouveau_lieu' => 'Atelier du Coquillat', 'nouveau_lieu_type' => $this->valeurId('stock.type_lieu', 'atelier')]), true, '/objets/nouveau?famille=velo');
        self::assertSame(303, $reponse->statut());
        $lieu = $this->ligne('SELECT id, type_id FROM stock_lieux');
        self::assertSame($this->valeurId('stock.type_lieu', 'atelier'), (int) $lieu['type_id']);
        self::assertSame((int) $lieu['id'], $this->nombre("SELECT lieu_id FROM stock_objets WHERE code = 'VELO-000001'"));
        self::assertSame(['stock.lieu', 'stock.objet'], $this->pdo->query("SELECT entite_type FROM journal WHERE type_evenement = 'creation' AND entite_type LIKE 'stock.%' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN));

        // Un lieu existe désormais : le bénévole choisit dans la liste et ne crée plus de lieu.
        $suivant = $nav->get('/objets/nouveau?famille=velo');
        self::assertStringContainsString('name="lieu"', $suivant->corps());
        self::assertStringNotContainsString('name="nouveau_lieu"', $suivant->corps());
        $refus = $nav->post('/objets', $this->saisie(['lieu' => (int) $lieu['id'], 'nouveau_lieu' => 'Cave', 'nouveau_lieu_type' => $this->valeurId('stock.type_lieu', 'local')]), true, '/objets/nouveau?famille=velo');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('Seul un gestionnaire peut créer un lieu.', $refus->corps());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_lieux'));

        // Le gestionnaire peut toujours en créer un depuis la fiche (case repliée par défaut).
        $gestionnaire = $this->gestionnaire('/objets/nouveau?famille=velo');
        $page = $gestionnaire->get('/objets/nouveau?famille=velo');
        self::assertStringContainsString('<details class="carte nouveau-lieu" id="nouveau-lieu">', $page->corps());
        self::assertSame(303, $gestionnaire->post('/objets', $this->saisie(['lieu' => (int) $lieu['id'], 'nouveau_lieu' => 'Cave', 'nouveau_lieu_type' => $this->valeurId('stock.type_lieu', 'local')]), true, '/objets/nouveau?famille=velo')->statut());
        self::assertSame('Cave', $this->ligne("SELECT l.nom FROM stock_objets o JOIN stock_lieux l ON l.id = o.lieu_id WHERE o.code = 'VELO-000002'")['nom'], 'le nouveau lieu remplace celui de la liste');

        // Lieu au nom déjà pris : rien n'est créé, ni lieu ni objet.
        $doublon = $gestionnaire->post('/objets', $this->saisie(['nouveau_lieu' => 'Cave', 'nouveau_lieu_type' => $this->valeurId('stock.type_lieu', 'local')]), true, '/objets/nouveau?famille=velo');
        self::assertSame(422, $doublon->statut());
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM stock_objets'));
    }

    public function testPhotosPrisesDesLaCreation(): void
    {
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $lieu = (string) $this->nombre('SELECT id FROM stock_lieux');
        $nav = $this->benevole();
        $formulaire = $nav->get('/objets/nouveau?famille=velo')->corps();
        self::assertStringContainsString('enctype="multipart/form-data"', $formulaire);
        self::assertStringContainsString('name="photo_camera" type="file" accept="image/*" capture="environment"', $formulaire, 'appareil photo');
        self::assertMatchesRegularExpression('#<label class="bouton bouton--secondaire" for="champ-photo_camera"><span aria-hidden="true">📷</span> Prendre une photo</label>#', $formulaire, 'un seul bouton « Prendre une photo »');
        self::assertMatchesRegularExpression('#<script src="/assets/js/photo\.js\?v=[0-9a-f]{10}" defer></script>#', $formulaire);
        self::assertStringContainsString('name="photo_galerie" type="file" accept="image/*">', $formulaire, 'photo déjà enregistrée (galerie)');

        $reponse = $nav->televerser('/objets', $this->saisie(['lieu' => $lieu]), [
            'photo_camera' => Images::jpegAvecGps($this->sources, 2000, 1500),
            'photo_galerie' => Images::png($this->sources, 400, 400),
        ], '/objets/nouveau?famille=velo');
        self::assertSame(303, $reponse->statut());
        self::assertSame('/objets/VELO-000001', $reponse->entete('Location'));
        self::assertSame(2, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'stock.objet'"));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'stock.objet' AND principale = 1"));

        // Photo refusée : l'objet est quand même enregistré, le refus est expliqué.
        file_put_contents($this->sources.'/faux.jpg', '<?php echo 1;');
        $refus = $nav->televerser('/objets', $this->saisie(['lieu' => $lieu, 'designation' => 'Vélo 2']), ['photo_galerie' => $this->sources.'/faux.jpg'], '/objets/nouveau?famille=velo');
        self::assertSame('/objets/VELO-000002#photos', $refus->entete('Location'));
        self::assertStringContainsString('Objet VELO-000002 enregistré, mais la photo a été refusée : Format refusé', html_entity_decode($nav->get('/objets/VELO-000002')->corps()));

        // Fiche invalide : rien n'est écrit, et on prévient que la photo est à reprendre.
        $invalide = $nav->televerser('/objets', $this->saisie(['lieu' => $lieu, 'designation' => '']), ['photo_camera' => Images::jpeg($this->sources, 100, 100)], '/objets/nouveau?famille=velo');
        self::assertSame(422, $invalide->statut());
        self::assertStringContainsString('la photo choisie doit être sélectionnée à nouveau', html_entity_decode($invalide->corps()));
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM stock_objets'));
    }

    public function testEnvoiTropLourdExplique(): void
    {
        $nav = $this->benevole();
        $taille = LimitesEnvoi::octets((string) \ini_get('post_max_size')) + 1;
        $reponse = $nav->kernel()->handle(Request::creer('POST', '/objets', [], ['Host' => 'portail.test'], [], ['REMOTE_ADDR' => '192.0.2.100', 'CONTENT_LENGTH' => (string) $taille]));
        self::assertSame(413, $reponse->statut());
        self::assertStringContainsString('Envoi trop lourd', $reponse->corps());

        self::assertSame(16 * 1024 * 1024, LimitesEnvoi::octets('16M'));
        self::assertSame(2 * 1024 ** 3, LimitesEnvoi::octets('2G'));
        self::assertSame(512 * 1024, LimitesEnvoi::octets('512k'));
        self::assertSame(0, LimitesEnvoi::octets(''));
    }
}
