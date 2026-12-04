<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration;

use Blobora\Core\Kernel\Config;
use Blobora\Core\Kernel\Console\Console;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Tests\Support\BaseDeTest;
use Blobora\Tests\Support\RacineTemporaire;
use PHPUnit\Framework\TestCase;

/** ACCEPTANCE_TESTS 2.1, 2.3, 2.6, 2.7, 2.8 — parcours HTTP de l'assistant et maintenance. */
final class AssistantHttpTest extends TestCase
{
    private const JETON = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private \PDO $pdo;

    private RacineTemporaire $racine;

    protected function setUp(): void
    {
        $this->pdo = BaseDeTest::pdoOuIgnorer($this);
        BaseDeTest::vider($this->pdo);
        $this->racine = new RacineTemporaire(copierMigrations: true);
    }

    protected function tearDown(): void
    {
        if (isset($this->racine)) {
            $this->racine->supprimer();
        }
        if (isset($this->pdo)) {
            BaseDeTest::vider($this->pdo);
        }
    }

    /**
     * Un nouveau noyau par requête, comme en production (une requête = un processus).
     *
     * @param array<string, mixed> $post
     */
    private function requete(string $methode, string $uri, array $post = []): Response
    {
        // Jamais de réseau en test : l'assistant ne lit pas le vrai catalogue des versions.
        $kernel = new Kernel($this->racine->chemin, Config::charger($this->racine->chemin.'/var', ['PORTAIL_MISES_A_JOUR_VERIFIER' => 'false']), new ModuleRegistry());
        if ([] !== $post) {
            $post['_jeton'] = self::JETON;
        }

        return $kernel->handle(Request::creer($methode, $uri, $post, ['Host' => 'portail.example.org'], ['pa_install_jeton' => self::JETON]));
    }

    /**
     * @param array<string, mixed> $surcharge
     *
     * @return array<string, mixed>
     */
    private function formulaire(array $surcharge = []): array
    {
        return $surcharge + [
            'db_hote' => '127.0.0.1',
            'db_port' => '3306',
            'db_base' => 'portail_test',
            'db_utilisateur' => BaseDeTest::utilisateur(),
            'db_mot_de_passe' => BaseDeTest::motDePasse(),
            'nom_portail' => 'Léognan en transition',
            'fuseau' => 'Europe/Paris',
            'environnement' => 'production',
            'admin_identifiant' => 'eric',
            'admin_nom' => 'Eric',
            'admin_mot_de_passe' => 'une phrase de passe solide',
            'admin_confirmation' => 'une phrase de passe solide',
            'action' => 'installer',
        ];
    }

    protected function assertPreconditions(): void
    {
        $dsn = BaseDeTest::dsn();
        if (!str_contains($dsn, 'host=127.0.0.1') || !str_contains($dsn, 'port=3306') || !str_contains($dsn, 'dbname=portail_test')) {
            self::markTestSkipped('Ce test suppose la base de test sur 127.0.0.1:3306/portail_test.');
        }
    }

    public function testTesterLaConnexion(): void
    {
        $mauvais = $this->requete('POST', '/install', $this->formulaire(['action' => 'tester', 'db_mot_de_passe' => 'faux']));
        self::assertSame(200, $mauvais->statut());
        self::assertStringContainsString('l&#039;utilisateur ou le mot de passe est incorrect', $mauvais->corps());
        self::assertStringNotContainsString('SQLSTATE', $mauvais->corps(), 'aucun détail technique affiché');
        self::assertStringNotContainsString('1045', $mauvais->corps());

        $bon = $this->requete('POST', '/install', $this->formulaire(['action' => 'tester']));
        self::assertStringContainsString('Connexion réussie.', $bon->corps());
        self::assertFileDoesNotExist($this->racine->chemin.'/var/config.php', 'un test n\'écrit rien');
    }

    public function testChercherLesModulesSansAccesAuCatalogue(): void
    {
        $page = $this->requete('GET', '/install');
        self::assertStringContainsString('Voir les modules disponibles', $page->corps());
        $reponse = $this->requete('POST', '/install', $this->formulaire(['action' => 'chercher_modules', '_jeton' => self::JETON]));
        self::assertSame(200, $reponse->statut());
        self::assertStringContainsString('ne joint pas le catalogue officiel', $reponse->corps(), 'sans réseau (ou vérification coupée), l\'assistant le dit et continue');
        self::assertFileDoesNotExist($this->racine->chemin.'/var/installed.lock');
    }

    public function testLesMotsDePasseAdministrateurNeSontJamaisReaffiches(): void
    {
        $reponse = $this->requete('POST', '/install', $this->formulaire(['admin_confirmation' => 'différente et assez longue']));

        self::assertSame(422, $reponse->statut());
        self::assertStringContainsString('Les deux mots de passe ne sont pas identiques.', $reponse->corps());
        self::assertStringNotContainsString('une phrase de passe solide', $reponse->corps());
        self::assertStringContainsString('value="Léognan en transition"', $reponse->corps(), 'les autres champs sont conservés');
    }

    public function testParcoursCompletPuisVerrouillage(): void
    {
        self::assertSame('/install', $this->requete('GET', '/')->entete('Location'));

        $resultat = $this->requete('POST', '/install', $this->formulaire());

        self::assertSame(200, $resultat->statut(), $resultat->corps());
        self::assertStringContainsString('Installation terminée avec succès', $resultat->corps());
        self::assertStringContainsString('Accéder au portail', $resultat->corps());
        self::assertFileExists($this->racine->chemin.'/var/installed.lock');

        self::assertSame(404, $this->requete('GET', '/install')->statut(), 'l\'assistant n\'existe plus');
        self::assertSame(404, $this->requete('POST', '/install', $this->formulaire())->statut());
        $accueil = $this->requete('GET', '/');
        self::assertSame(302, $accueil->statut(), 'le portail installé demande de se connecter');
        self::assertStringStartsWith('/connexion', (string) $accueil->entete('Location'));
        self::assertSame(200, $this->requete('GET', '/connexion')->statut());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE role = 'admin'")->fetchColumn());
    }

    /** Phase 20 : option « charger les données de démonstration » de l'assistant. */
    public function testInstallationAvecDemonstration(): void
    {
        $kernel = new Kernel($this->racine->chemin, Config::charger($this->racine->chemin.'/var', []), new ModuleRegistry([new \Blobora\Modules\Stock\Module()]));
        $resultat = $kernel->handle(Request::creer('POST', '/install', $this->formulaire(['modules' => ['stock'], 'demo' => '1', '_jeton' => self::JETON]), ['Host' => 'portail.example.org'], ['pa_install_jeton' => self::JETON]));

        self::assertSame(200, $resultat->statut(), $resultat->corps());
        self::assertStringContainsString('Installation terminée avec succès', $resultat->corps());
        self::assertSame('no-store', $resultat->entete('Cache-Control'));
        self::assertSame(4, preg_match_all('#<code>demo-[a-z]+</code></td><td><code>[a-z2-9]{4}-[a-z2-9]{4}-[a-z2-9]{4}</code>#', $resultat->corps()));
        self::assertSame(35, (int) $this->pdo->query('SELECT COUNT(*) FROM stock_objets WHERE is_demo = 1')->fetchColumn());
        self::assertSame('true', $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'demo.actif'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal j JOIN utilisateurs u ON u.id = j.utilisateur_id WHERE j.entite_type = 'demo' AND u.identifiant = 'eric'")->fetchColumn(), 'chargée au nom de l\'administrateur installé');
    }

    public function testMaintenanceTantQuUneMigrationAttend(): void
    {
        $this->requete('POST', '/install', $this->formulaire());
        self::assertSame(200, $this->requete('GET', '/connexion')->statut());

        // Nouvelle version déployée : une migration du noyau attend.
        $this->racine->ajouterMigration('0099_essai_maintenance.sql', 'CREATE TABLE essai_maintenance (id INT);');

        $page = $this->requete('GET', '/');
        self::assertSame(503, $page->statut());
        self::assertStringContainsString('Mise à jour en cours', $page->corps());
        self::assertSame('300', $page->entete('Retry-After'));
        self::assertNotNull($page->entete('Content-Security-Policy'));
        self::assertSame(503, $this->requete('GET', '/api/v1/x')->statut());
        self::assertSame(200, $this->requete('GET', '/sante')->statut(), '/sante reste disponible pour la supervision');

        // Mise à jour comme le ferait deploy.sh : bin/console migrate.
        $kernel = new Kernel($this->racine->chemin, Config::charger($this->racine->chemin.'/var', []), new ModuleRegistry());
        $sortie = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        self::assertSame(0, (new Console($kernel, $sortie, $sortie))->executer(['migrate']));

        self::assertSame(200, $this->requete('GET', '/connexion')->statut());
        self::assertStringContainsString('Migration appliquée : core/0099 essai maintenance', implode('', $this->racine->logs()), 'une ligne de journal technique est écrite');
    }
}
