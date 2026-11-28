<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Infrastructure\Persistence\Migrateur;
use PortailAsso\Core\Kernel\Console\Console;
use PortailAsso\Modules\Stock\Module as ModuleStock;
use PortailAsso\Tests\Support\PortailInstalle;

/**
 * ACCEPTANCE_TESTS 5.1 et 5.2 — activer le Stock sur un portail installé sans
 * lui (cas du VPS), appliquer ses migrations, puis le désactiver sans erreur.
 */
final class ActivationTest extends PortailInstalle
{
    public function testActiverPuisDesactiverLeModule(): void
    {
        $admin = $this->navigateur([new ModuleStock()]);
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $parametres = $admin->get('/admin/parametres/modules');
        self::assertStringContainsString('href="/admin/parametres/modules/stock/activer"', $parametres->corps(), 'carte du module inactif (phase 42)');
        self::assertSame(404, $admin->get('/stock/referentiels')->statut(), 'inactif : routes absentes');

        $confirmation = $admin->get('/admin/parametres/modules/stock/activer');
        self::assertStringContainsString('ajoute des tables à la base', $confirmation->corps(), 'la mise à jour est annoncée');
        $activation = $admin->post('/admin/parametres/modules/stock/activer', [], true, '/admin/parametres/modules/stock/activer');
        self::assertSame(303, $activation->statut());
        self::assertSame('/mise-a-jour', $activation->entete('Location'));
        self::assertSame(503, $admin->get('/')->statut(), 'maintenance tant que les migrations du module attendent');

        $kernel = $admin->kernel();
        $kernel->demarrer();
        $kernel->conteneur()->get(Migrateur::class)->appliquer();
        self::assertSame(200, $admin->get('/stock/referentiels')->statut());
        self::assertStringContainsString('href="/stock/referentiels"', $admin->get('/admin')->corps());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE entite_type = 'parametre' AND champ = 'modules.actifs'")->fetchColumn());

        self::assertStringContainsString('Vos données sont conservées', $admin->get('/admin/parametres/modules/stock/desactiver')->corps());
        self::assertSame(303, $admin->post('/admin/parametres/modules/stock/desactiver', [], true, '/admin/parametres/modules/stock/desactiver')->statut());
        $accueil = $admin->get('/');
        self::assertSame(200, $accueil->statut());
        self::assertStringNotContainsString('/stock/referentiels', $admin->get('/admin')->corps());
        self::assertSame(404, $admin->get('/espaces/stock')->statut(), 'plus d\'espace Stock');
        self::assertSame(404, $admin->get('/stock/referentiels')->statut());
        self::assertSame(404, $admin->get('/admin/listes/stock.etat')->statut(), 'listes d\'un module inactif masquées');
        self::assertStringNotContainsString('États physiques', $admin->get('/admin/listes')->corps());
        self::assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM stock_familles')->fetchColumn(), 'données conservées');
    }

    public function testModuleInconnuRefuse(): void
    {
        $admin = $this->navigateur([new ModuleStock()]);
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/parametres/modules');
        $admin->post('/admin/parametres/modules', ['modules' => ['stock', 'pirate']], true, '/admin/parametres/modules');
        self::assertSame('[]', (string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'modules.actifs'")->fetchColumn());
        self::assertStringContainsString('Module inconnu', $admin->get('/admin/parametres/modules')->corps());
    }

    public function testActivationEnLigneDeCommande(): void
    {
        $sortie = fopen('php://memory', 'w+');
        $erreur = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        self::assertIsResource($erreur);
        $console = new Console($this->navigateur([new ModuleStock()])->kernel(), $sortie, $erreur);
        self::assertSame(0, $console->executer(['modules:activer', 'stock']));
        self::assertSame(1, (new Console($this->navigateur([new ModuleStock()])->kernel(), $sortie, $erreur))->executer(['modules:activer', 'inconnu']));
        self::assertSame(0, (new Console($this->navigateur([new ModuleStock()])->kernel(), $sortie, $erreur))->executer(['migrate']));
        rewind($sortie);
        $texte = (string) stream_get_contents($sortie);
        self::assertStringContainsString('Module stock activé.', $texte);
        self::assertStringContainsString('bin/console migrate', $texte);
        self::assertSame(['0001', '0002', '0003', '0004', '0005', '0006', '0007', '0008', '0009', '0010', '0011', '0012', '0013'], $this->pdo->query("SELECT version FROM migrations WHERE composant = 'stock' ORDER BY version")->fetchAll(\PDO::FETCH_COLUMN));
    }
}
