<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Tests\Support\Images;
use PortailAsso\Tests\Support\Navigateur;

/** ACCEPTANCE_TESTS 6.7 et références des objets aux référentiels. */
final class PhotosObjetTest extends StockInstalle
{
    private string $code;

    private string $sources;

    private Navigateur $nav;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sources = $this->racine->chemin.'/sources';
        mkdir($this->sources);
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $this->creerCompte('bernard', Role::Benevole);
        $this->nav = $this->navigateur(ip: '192.0.2.90');
        $this->nav->connecter('bernard', self::MOT_DE_PASSE);
        $this->nav->get('/objets/nouveau?famille=velo');
        $reponse = $this->nav->post('/objets', [
            'famille' => 'velo',
            'categorie' => (string) $this->nombre("SELECT id FROM stock_categories WHERE code = 'ville'"),
            'designation' => 'Vélo de ville',
            'etat' => (string) $this->valeurId('stock.etat', 'bon'),
            'destination' => (string) $this->valeurId('stock.destination', 'vente'),
            'lieu' => (string) $this->nombre("SELECT id FROM stock_lieux WHERE nom = 'Atelier'"),
            'date_entree' => '2026-11-01',
            'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'),
        ], true, '/objets/nouveau?famille=velo');
        $this->code = substr((string) $reponse->entete('Location'), \strlen('/objets/'));
    }

    private function envoyer(string $chemin): int
    {
        $this->nav->get('/objets/'.$this->code);

        return $this->nav->televerser('/objets/'.$this->code.'/photos', [], ['photo' => $chemin], '/objets/'.$this->code)->statut();
    }

    /** @return list<array{id: int, uuid: string, principale: int}> dans l'ordre d'affichage */
    private function photos(): array
    {
        return array_map(
            static fn (array $l): array => ['id' => (int) $l['id'], 'uuid' => (string) $l['uuid'], 'principale' => (int) $l['principale']],
            $this->pdo->query("SELECT p.id, f.uuid, p.principale FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.entite_type = 'stock.objet' ORDER BY p.principale DESC, p.ordre, p.id")->fetchAll(\PDO::FETCH_ASSOC),
        );
    }

    public function testAjouterOrdonnerChoisirLaPrincipaleEtRetirer(): void
    {
        $fiche = $this->nav->get('/objets/'.$this->code);
        self::assertStringContainsString('name="photos[]" type="file" accept="image/*" multiple required', $fiche->corps(), 'plusieurs photos ; appareil ou galerie au téléphone');
        self::assertStringContainsString('enctype="multipart/form-data"', $fiche->corps());

        self::assertSame(303, $this->envoyer(Images::jpegAvecGps($this->sources, 2400, 1200)));
        self::assertSame(303, $this->envoyer(Images::png($this->sources, 300, 300)));
        file_put_contents($this->sources.'/script.jpg', '<?php echo 1;');
        self::assertSame(303, $this->envoyer($this->sources.'/script.jpg'));
        self::assertStringContainsString('seules les images JPEG, PNG et WebP', html_entity_decode($this->nav->get('/objets/'.$this->code)->corps()));

        [$premiere, $seconde] = $this->photos();
        self::assertSame([1, 0], [$premiere['principale'], $seconde['principale']], 'la première photo devient principale');
        self::assertSame([1, 1], [$this->nombre('SELECT nb_references FROM fichiers WHERE uuid = ?', [$premiere['uuid']]), $this->nombre('SELECT nb_references FROM fichiers WHERE uuid = ?', [$seconde['uuid']])]);
        $chemin = $this->racine->chemin.'/var/uploads/'.(string) $this->ligne('SELECT chemin FROM fichiers WHERE uuid = ?', [$premiere['uuid']])['chemin'];
        self::assertStringNotContainsString('TRACE-EXIF', (string) file_get_contents($chemin), 'critères 4.5 à 4.8 : EXIF et GPS effacés');

        $liste = $this->nav->get('/objets');
        self::assertStringContainsString('/media/'.$premiere['uuid'].'/miniature', $liste->corps(), 'miniature dans la liste');
        $anonyme = $this->navigateur(ip: '192.0.2.91');
        self::assertSame(403, $anonyme->get('/media/'.$premiere['uuid'])->statut(), 'photo d\'objet : connexion exigée');

        $this->nav->get('/objets/'.$this->code);
        self::assertSame(303, $this->nav->post('/objets/'.$this->code.'/photos/'.$seconde['id'].'/principale', [], true, '/objets/'.$this->code)->statut());
        self::assertSame([$seconde['id'], $premiere['id']], array_column($this->photos(), 'id'));
        self::assertSame(1, $this->photos()[0]['principale']);
        $this->nav->post('/objets/'.$this->code.'/photos/'.$premiere['id'].'/monter', [], true, '/objets/'.$this->code);
        self::assertSame([$premiere['id'], $seconde['id']], array_column($this->photos(), 'id'), 'la première de l\'ordre redevient principale');

        self::assertSame(303, $this->nav->post('/objets/'.$this->code.'/photos/'.$premiere['id'].'/supprimer', [], true, '/objets/'.$this->code)->statut());
        self::assertSame([['id' => $seconde['id'], 'uuid' => $seconde['uuid'], 'principale' => 1]], $this->photos(), 'la restante devient principale');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM fichiers WHERE uuid = ?', [$premiere['uuid']]), 'fichier plus référencé : effacé');
        self::assertFileDoesNotExist($chemin);

        $autre = $this->nombre('SELECT COUNT(*) FROM photos') + 999;
        self::assertSame(404, $this->nav->post('/objets/'.$this->code.'/photos/'.$autre.'/supprimer', [], true, '/objets/'.$this->code)->statut());
        self::assertSame(
            ['creation', 'photo_ajoutee', 'photo_ajoutee', 'photo_principale', 'photo_deplacee', 'photo_retiree'],
            $this->pdo->query("SELECT type_evenement FROM journal WHERE entite_type = 'stock.objet' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN),
        );

        $this->creerCompte('lucie', Role::Lecteur);
        $lecteur = $this->navigateur(ip: '192.0.2.92');
        $lecteur->connecter('lucie', self::MOT_DE_PASSE);
        self::assertSame(403, $lecteur->post('/objets/'.$this->code.'/photos/'.$seconde['id'].'/supprimer', [], true, '/objets/'.$this->code)->statut());
    }

    public function testReferencesDesObjetsAuxReferentiels(): void
    {
        $gestionnaire = $this->gestionnaire('/admin/listes/stock.etat');
        $bon = $this->valeurId('stock.etat', 'bon');
        $tresBon = $this->valeurId('stock.etat', 'tres_bon');
        self::assertStringContainsString('Utilisée 1 fois.', $gestionnaire->get('/admin/listes/stock.etat/valeurs/'.$bon)->corps());
        $gestionnaire->post('/admin/listes/stock.etat/valeurs/'.$bon.'/fusionner', ['cible' => (string) $tresBon], true, '/admin/listes/stock.etat');
        self::assertSame($tresBon, $this->nombre('SELECT etat_id FROM stock_objets WHERE code = ?', [$this->code]), 'fusion appliquée aux objets');

        $atelier = $this->nombre("SELECT id FROM stock_lieux WHERE nom = 'Atelier'");
        $page = $gestionnaire->get('/stock/lieux/'.$atelier);
        self::assertStringNotContainsString('/supprimer"', $page->corps(), 'lieu utilisé : pas de suppression');
        $ville = $this->nombre("SELECT id FROM stock_categories WHERE code = 'ville'");
        $gestionnaire->post('/stock/familles/velo/categories/'.$ville.'/supprimer', [], true, '/stock/familles/velo');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_categories WHERE id = ?', [$ville]), 'catégorie utilisée : non supprimée');

        // Valeur, catégorie et lieu désactivés restent acceptés pour l'objet qui les porte.
        $this->pdo->exec('UPDATE stock_lieux SET actif = 0 WHERE id = '.$atelier);
        $this->pdo->exec('UPDATE stock_categories SET actif = 0 WHERE id = '.$ville);
        $this->nav->get('/objets/'.$this->code.'/modifier');
        $reponse = $this->nav->post('/objets/'.$this->code, [
            'version' => (string) $this->nombre('SELECT version FROM stock_objets WHERE code = ?', [$this->code]),
            'categorie' => (string) $ville, 'designation' => 'Vélo de ville bleu', 'etat' => (string) $tresBon,
            'destination' => (string) $this->valeurId('stock.destination', 'vente'), 'lieu' => (string) $atelier,
            'date_entree' => '2026-11-01', 'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'),
        ], true, '/objets/'.$this->code.'/modifier');
        self::assertSame(303, $reponse->statut());
    }
}
