<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Stock;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Tests\Support\Images;
use Blobora\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 21 — écran Maintenance : rapport d'orphelins exact sur
 * un jeu construit, délai de grâce respecté, suppression journalisée et limitée
 * aux orphelins ; cohérence base ↔ fichiers ; caches (disponibilités, quantités,
 * compteurs) corrigés par la maintenance quotidienne ; photos introuvables et
 * photos de fiches disparues retirées d'un clic.
 */
final class MaintenanceTest extends StockInstalle
{
    private string $uploads;

    private function creerObjet(Navigateur $nav, int $lieu, string $designation): string
    {
        $velo = $this->nombre("SELECT id FROM stock_familles WHERE code = 'velo'");
        $nav->get('/objets/nouveau?famille=velo');
        $reponse = $nav->post('/objets', [
            'famille' => 'velo', 'categorie' => (string) $this->nombre("SELECT id FROM stock_categories WHERE famille_id = ? AND code = 'ville'", [$velo]),
            'designation' => $designation, 'etat' => (string) $this->valeurId('stock.etat', 'bon'), 'destination' => (string) $this->valeurId('stock.destination', 'pret'),
            'lieu' => (string) $lieu, 'date_entree' => date('Y-m-d'), 'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'),
        ], true, '/objets/nouveau?famille=velo');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $code = substr((string) $reponse->entete('Location'), \strlen('/objets/'));
        $nav->get('/objets/'.$code);
        self::assertSame(303, $nav->televerser('/objets/'.$code.'/photos', [], ['photo' => Images::jpeg($this->racine->chemin.'/sources', 640, 480, $code.'.jpg')], '/objets/'.$code)->statut());

        return $code;
    }

    /** @return array{chemin: string, miniature: string, id: int} */
    private function fichierDe(string $code): array
    {
        $ligne = $this->ligne("SELECT f.id, f.chemin, f.chemin_miniature FROM fichiers f JOIN photos p ON p.fichier_id = f.id JOIN stock_objets o ON o.id = p.entite_id AND p.entite_type = 'stock.objet' WHERE o.code = ?", [$code]);

        return ['chemin' => (string) $ligne['chemin'], 'miniature' => (string) $ligne['chemin_miniature'], 'id' => (int) $ligne['id']];
    }

    /** @return list<string> */
    private function orphelinsEnAttente(): array
    {
        return array_map('strval', $this->pdo->query('SELECT chemin FROM fichiers_orphelins WHERE supprime_le IS NULL ORDER BY chemin')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testControlesOrphelinsEtReparations(): void
    {
        mkdir($this->racine->chemin.'/sources');
        $this->uploads = $this->racine->chemin.'/var/uploads';
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $lieu = (int) $this->pdo->lastInsertId();
        $admin = $this->navigateur(ip: '192.0.2.211');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $intact = $this->creerObjet($admin, $lieu, 'Vélo intact');
        $perdu = $this->creerObjet($admin, $lieu, 'Vélo à la photo perdue');
        $admin->get('/articles/nouveau');
        $article = substr((string) $admin->post('/articles', ['designation' => 'Chambre à air', 'categorie' => (string) $this->valeurId('stock.categorie_article', 'chambres_a_air'),
            'unite' => (string) $this->valeurId('stock.unite', 'piece'), 'etat' => 'neuf', 'quantite_initiale' => '4', 'lieu_initial' => (string) $lieu], true, '/articles/nouveau')->entete('Location'), \strlen('/articles/'));

        // Tout est cohérent au départ.
        $page = $admin->get('/admin/maintenance');
        self::assertSame(200, $page->statut());
        self::assertSame(6, substr_count($page->corps(), 'Cohérent</span>'), 'dont la vérification des versions (phase 47)');
        self::assertStringContainsString('Aucun fichier orphelin.', $page->corps());
        self::assertStringContainsString('4 fichier(s)', self::texte($page->corps()), 'deux photos et leurs miniatures');

        // Jeu construit d'incohérences.
        $intactF = $this->fichierDe($intact);
        $perduF = $this->fichierDe($perdu);
        unlink($this->uploads.'/'.$perduF['chemin']);
        mkdir($this->uploads.'/2026/01', 0o777, true);
        file_put_contents($this->uploads.'/2026/01/inconnu.jpg', str_repeat('x', 2048));
        file_put_contents($this->uploads.'/2026/01/.cache', 'caché : ignoré');
        file_put_contents($this->uploads.'/2026/01/sans-fiche.png', str_repeat('y', 1024));
        $this->pdo->exec("INSERT INTO fichiers (uuid, chemin, type_mime, taille_octets, sha256, nb_references, cree_le) VALUES
            ('11111111-1111-4111-8111-111111111111', '2026/01/sans-fiche.png', 'image/png', 1024, REPEAT('a', 64), 0, UTC_TIMESTAMP() - INTERVAL 2 DAY)");
        $this->pdo->exec("INSERT INTO fichiers (uuid, chemin, type_mime, taille_octets, sha256, nb_references, cree_le) VALUES
            ('22222222-2222-4222-8222-222222222222', '2026/01/fiche-disparue.png', 'image/png', 512, REPEAT('b', 64), 1, UTC_TIMESTAMP() - INTERVAL 2 DAY)");
        file_put_contents($this->uploads.'/2026/01/fiche-disparue.png', str_repeat('z', 512));
        $this->pdo->exec("INSERT INTO photos (fichier_id, entite_type, entite_id, ordre, principale) SELECT id, 'stock.objet', 999999, 10, 1 FROM fichiers WHERE uuid = '22222222-2222-4222-8222-222222222222'");
        $this->pdo->prepare('UPDATE fichiers SET nb_references = 5 WHERE id = ?')->execute([$intactF['id']]);
        $this->pdo->prepare("UPDATE stock_objets SET disponibilite_cache = 'sorti' WHERE code = ?")->execute([$intact]);
        $this->pdo->prepare('UPDATE stock_articles_quantites q JOIN stock_articles a ON a.id = q.article_id SET q.quantite = 9 WHERE a.code = ?')->execute([$article]);

        $texte = self::texte($admin->get('/admin/maintenance')->corps());
        self::assertStringContainsString($perduF['chemin'], $texte, 'photo introuvable signalée');
        self::assertStringContainsString($intact.' : mémorisée « sorti », calculée « disponible »', $texte);
        self::assertStringContainsString($article.' — Atelier : enregistrée 9', $texte);
        self::assertStringContainsString($intactF['chemin'].' : 5 enregistrée(s), 1 réelle(s)', $texte);
        self::assertStringContainsString('stock.objet n° 999999', $texte);

        // Maintenance quotidienne : caches corrigés, orphelins détectés (rien n'est supprimé).
        $admin->get('/admin/maintenance');
        self::assertSame(303, $admin->post('/admin/maintenance/taches', [], true, '/admin/maintenance')->statut());
        self::assertSame('disponible', $this->ligne('SELECT disponibilite_cache FROM stock_objets WHERE code = ?', [$intact])['disponibilite_cache']);
        self::assertSame(4, $this->nombre('SELECT q.quantite FROM stock_articles_quantites q JOIN stock_articles a ON a.id = q.article_id WHERE a.code = ?', [$article]));
        self::assertSame(1, $this->nombre('SELECT nb_references FROM fichiers WHERE id = ?', [$intactF['id']]));
        self::assertSame(['2026/01/inconnu.jpg', '2026/01/sans-fiche.png'], $this->orphelinsEnAttente(), 'rapport exact : fichier inconnu et ligne sans référence, rien d\'autre');
        self::assertGreaterThanOrEqual(1, $this->nombre("SELECT COUNT(*) FROM taches_executions WHERE nom = 'core.maintenance' AND resultat = 'ok'"));

        // Délai de grâce : rien n'est supprimable avant 7 jours.
        $page = $admin->get('/admin/maintenance');
        self::assertStringNotContainsString('action="/admin/maintenance/orphelins/supprimer"', $page->corps());
        self::assertSame(303, $admin->post('/admin/maintenance/orphelins/supprimer', ['confirmer' => '1'], true, '/admin/maintenance')->statut());
        self::assertFileExists($this->uploads.'/2026/01/inconnu.jpg');
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'purge_orphelins'"));

        // Photo de fiche disparue : détachée ; son fichier devient orphelin à son tour.
        self::assertSame(303, $admin->post('/admin/maintenance/controles/stock.photos_sans_fiche', [], true, '/admin/maintenance')->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM photos WHERE entite_id = 999999'));
        self::assertSame(303, $admin->post('/admin/maintenance/orphelins/rechercher', [], true, '/admin/maintenance')->statut());
        self::assertSame(['2026/01/fiche-disparue.png', '2026/01/inconnu.jpg', '2026/01/sans-fiche.png'], $this->orphelinsEnAttente());

        // Délai écoulé pour deux d'entre eux : suppression avec confirmation, journalisée.
        $this->pdo->exec("UPDATE fichiers_orphelins SET detecte_le = UTC_TIMESTAMP() - INTERVAL 8 DAY WHERE chemin IN ('2026/01/inconnu.jpg', '2026/01/sans-fiche.png')");
        $page = $admin->get('/admin/maintenance');
        self::assertStringContainsString('suppression définitive des 2 fichier(s)', self::texte($page->corps()));
        self::assertSame(303, $admin->post('/admin/maintenance/orphelins/supprimer', [], true, '/admin/maintenance')->statut());
        self::assertFileExists($this->uploads.'/2026/01/inconnu.jpg', 'sans confirmation : rien');
        self::assertSame(303, $admin->post('/admin/maintenance/orphelins/supprimer', ['confirmer' => '1'], true, '/admin/maintenance')->statut());
        self::assertFileDoesNotExist($this->uploads.'/2026/01/inconnu.jpg');
        self::assertFileDoesNotExist($this->uploads.'/2026/01/sans-fiche.png');
        self::assertFileExists($this->uploads.'/2026/01/.cache');
        self::assertFileExists($this->uploads.'/2026/01/fiche-disparue.png', 'délai de grâce pas écoulé');
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM fichiers WHERE uuid = '11111111-1111-4111-8111-111111111111'"));
        self::assertSame(['2026/01/fiche-disparue.png'], $this->orphelinsEnAttente());
        $journal = $this->ligne("SELECT contexte FROM journal WHERE entite_type = 'maintenance' AND type_evenement = 'purge_orphelins'");
        self::assertSame(['nombre' => 2, 'octets' => 3072], json_decode((string) $journal['contexte'], true));
        // Les fichiers utilisés sont intacts.
        self::assertFileExists($this->uploads.'/'.$intactF['chemin']);
        self::assertFileExists($this->uploads.'/'.$intactF['miniature']);

        // Photo introuvable : retirée de sa fiche, journalisé.
        self::assertSame(303, $admin->post('/admin/maintenance/controles/core.fichiers_absents', [], true, '/admin/maintenance')->statut());
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM photos p JOIN stock_objets o ON o.id = p.entite_id AND p.entite_type = 'stock.objet' WHERE o.code = ?", [$perdu]));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'photo_retiree' AND entite_type = 'stock.objet'"));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM fichiers WHERE id = ?', [$perduF['id']]));
        self::assertFileDoesNotExist($this->uploads.'/'.$perduF['miniature']);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM photos'), 'seule la photo du vélo intact reste');

        $texte = self::texte($admin->get('/admin/maintenance')->corps());
        self::assertSame(6, substr_count($texte, 'Cohérent'));
        self::assertSame(404, $admin->post('/admin/maintenance/controles/core.inconnu', [], true, '/admin/maintenance')->statut());
    }

    public function testReserveeALAdministrateur(): void
    {
        $this->creerCompte('gaston', Role::Gestionnaire);
        $nav = $this->navigateur(ip: '192.0.2.212');
        $nav->connecter('gaston', self::MOT_DE_PASSE);
        self::assertSame(403, $nav->get('/admin/maintenance')->statut());
        self::assertSame(403, $nav->post('/admin/maintenance/orphelins/supprimer', ['confirmer' => '1'], true, '/')->statut());
        self::assertSame(403, $nav->post('/admin/maintenance/controles/stock.disponibilites', [], true, '/')->statut());
    }
}
