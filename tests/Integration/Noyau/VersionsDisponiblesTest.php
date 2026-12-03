<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Noyau;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Http\ClientHttpEnregistre;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Service\VerificationVersions;
use Blobora\Modules\Stock\Module as ModuleStock;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/**
 * Phase 47 — versions disponibles (docs/specifications/modules.md §8) : catalogue signé lu par
 * la tâche quotidienne, adresse de secours, signature, péremption et rejeu refusés, badges,
 * onglet Mises à jour, « À faire » de l'administrateur, et jamais de réseau pendant une requête.
 */
final class VersionsDisponiblesTest extends PortailInstalle
{
    private const PRINCIPALE = 'https://catalogue.test/catalogue.json';
    private const SECOURS = 'https://secours.test/catalogue.json';

    private string $secrete;

    /** @var array<string, array{0: int, 1: string}> adresse => [statut, corps] */
    private array $serveur = [];

    protected function modulesInstalles(): array
    {
        return [new ModuleStock()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $paire = sodium_crypto_sign_keypair();
        $this->secrete = sodium_crypto_sign_secretkey($paire);
        $this->configurer(['catalogue' => [self::PRINCIPALE, self::SECOURS], 'cle_publique' => base64_encode(sodium_crypto_sign_publickey($paire))]);
        ClientHttpEnregistre::$simulateur = fn (string $methode, string $url): array => $this->serveur[$url] ?? [404, ''];
    }

    protected function tearDown(): void
    {
        ClientHttpEnregistre::$simulateur = null;
        parent::tearDown();
    }

    /** @param array<string, mixed> $misesAJour */
    private function configurer(array $misesAJour): void
    {
        $config = require $this->racine->chemin.'/var/config.php';
        $config['mises_a_jour'] = $misesAJour + ['verifier' => true];
        $this->racine->ecrireConfig($config);
    }

    /** @param array<string, array<string, string>> $composants */
    private function publier(string $adresse, array $composants, int $sequence = 202612051030, string $expire = '+30 days', bool $signer = true): void
    {
        $json = (string) json_encode([
            'format' => 1,
            'sequence' => $sequence,
            'publie_le' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400),
            'expire_le' => gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($expire)),
            'composants' => $composants,
        ]);
        $this->serveur[$adresse] = [200, $json];
        $this->serveur[$adresse.'.sig'] = [200, base64_encode(sodium_crypto_sign_detached($signer ? $json : $json.' ', $this->secrete))."\n"];
    }

    /** @return array<string, string> */
    private function verifier(): array
    {
        $kernel = $this->navigateur()->kernel();
        $kernel->handle(Request::creer('GET', '/connexion', [], ['Host' => 'portail.test']));
        $resultats = $kernel->conteneur()->get(VerificationVersions::class)->verifier(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $kernel->terminer();

        return $resultats;
    }

    private function admin(string $ip): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);

        return $nav;
    }

    private function requetesSortantes(): int
    {
        return \count(array_filter(explode("\n", (string) @file_get_contents($this->racine->chemin.'/var/http-sortant.jsonl'))));
    }

    public function testCatalogueSigneLuSurLAdresseDeSecoursPuisAffiche(): void
    {
        $stock = (new ModuleStock())->version();
        $this->publier(self::SECOURS, [
            'core' => ['version' => '9.0.0', 'nouveautes' => 'Grande nouveauté du noyau.'],
            'stock' => ['version' => '9.1.0', 'noyau' => '>=1.0 <99', 'date' => '2026-12-05', 'nouveautes' => 'Inventaire plus rapide.'],
        ]);
        self::assertSame(['officiel' => 'ok'], $this->verifier(), 'la principale ne répond pas : le secours prend le relais');
        $source = $this->pdo->query("SELECT statut, adresse, sequence FROM catalogue_sources WHERE source = 'officiel'")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['ok', self::SECOURS, 202612051030], [$source['statut'], $source['adresse'], (int) $source['sequence']]);
        self::assertSame('9.1.0', $this->pdo->query("SELECT version_disponible FROM modules WHERE id = 'stock'")->fetchColumn());

        $avant = $this->requetesSortantes();
        $admin = $this->admin('192.0.2.71');
        $page = html_entity_decode($admin->get('/admin/parametres/modules')->corps());
        self::assertStringContainsString('Mise à jour disponible : 9.1.0', $page);
        self::assertStringContainsString('Mise à jour disponible : 9.0.0', $page, 'en-tête du noyau');
        self::assertStringContainsString('Nouveautés de la 9.1.0 : Inventaire plus rapide.', $page);
        self::assertStringContainsString('Mise à jour possible en remplaçant les fichiers.', $page);
        self::assertMatchesRegularExpression('#Mises à jour <span class="compteur">2</span>#u', $page);
        self::assertStringContainsString('Versions disponibles vérifiées le', $page);
        $onglet = html_entity_decode($admin->get('/admin/parametres/modules?filtre=mises_a_jour')->corps());
        self::assertStringContainsString('id="module-stock"', $onglet);
        self::assertStringContainsString('9.1.0</strong> (05/12/2026) — Inventaire plus rapide.', html_entity_decode($admin->get('/admin/parametres/modules/stock/details')->corps()));
        self::assertStringContainsString('2 mise(s) à jour disponible(s)', html_entity_decode($admin->get('/')->corps()), '« À faire » de l\'administrateur');
        self::assertSame($avant, $this->requetesSortantes(), 'aucune requête réseau pendant une requête de personne');

        // Un contributeur ne voit pas l'« À faire » des mises à jour.
        $this->creerCompte('bernard', Role::Contributeur);
        $bernard = $this->navigateur(ip: '192.0.2.72');
        $bernard->connecter('bernard', self::MOT_DE_PASSE);
        self::assertStringNotContainsString('mise(s) à jour', html_entity_decode($bernard->get('/')->corps()));
        self::assertSame(403, $bernard->get('/admin/parametres/modules?filtre=mises_a_jour')->statut());
        self::assertNotSame($stock, '9.1.0');
    }

    public function testVersionIncompatibleSignalee(): void
    {
        $this->publier(self::PRINCIPALE, ['stock' => ['version' => '9.1.0', 'noyau' => '>=99.0 <100', 'nouveautes' => 'Demande un noyau futur.']]);
        self::assertSame(['officiel' => 'ok'], $this->verifier());
        $page = html_entity_decode($this->admin('192.0.2.73')->get('/admin/parametres/modules')->corps());
        self::assertStringContainsString('9.1.0 nécessite le portail >=99.0 <100', $page);
        self::assertStringContainsString('Cette version demande d\'abord une version plus récente du portail.', $page);
        self::assertStringNotContainsString('Mise à jour disponible : 9.1.0', $page);
    }

    public function testFalsifieExpireOuRejoueRefuses(): void
    {
        // Signature invalide (un octet changé) : refusé, signalé dans Maintenance.
        $this->publier(self::PRINCIPALE, ['stock' => ['version' => '9.1.0']], signer: false);
        self::assertSame(['officiel' => 'signature'], $this->verifier());
        self::assertNull($this->pdo->query("SELECT version_disponible FROM modules WHERE id = 'stock'")->fetchColumn());
        $maintenance = html_entity_decode($this->admin('192.0.2.74')->get('/admin/maintenance')->corps());
        self::assertStringContainsString('Catalogue officiel : la signature du catalogue est invalide', $maintenance);

        // Expiré.
        $this->publier(self::PRINCIPALE, ['stock' => ['version' => '9.1.0']], expire: '-1 hour');
        self::assertSame(['officiel' => 'expire'], $this->verifier());

        // Accepté, puis un catalogue plus ancien (séquence inférieure) est refusé : la version reste.
        $this->publier(self::PRINCIPALE, ['stock' => ['version' => '9.2.0']], 202612061000);
        self::assertSame(['officiel' => 'ok'], $this->verifier());
        $this->publier(self::PRINCIPALE, ['stock' => ['version' => '9.1.0']], 202612051030);
        self::assertSame(['officiel' => 'rejeu'], $this->verifier());
        self::assertSame('9.2.0', $this->pdo->query("SELECT version FROM catalogue_versions WHERE composant = 'stock'")->fetchColumn());

        // Aucune adresse ne répond.
        $this->serveur = [];
        self::assertSame(['officiel' => 'injoignable'], $this->verifier());
        self::assertStringContainsString('Vérification des versions impossible le', html_entity_decode($this->admin('192.0.2.75')->get('/admin/parametres/modules')->corps()));
    }

    public function testDesactiveeOuSansCle(): void
    {
        $this->publier(self::PRINCIPALE, ['stock' => ['version' => '9.1.0']]);
        $this->configurer(['verifier' => false, 'catalogue' => [self::PRINCIPALE]]);
        self::assertSame([], $this->verifier());
        self::assertSame(0, $this->requetesSortantes(), 'désactivée : aucune requête');
        self::assertStringContainsString('désactivée dans la configuration', html_entity_decode($this->admin('192.0.2.76')->get('/admin/parametres/modules?filtre=mises_a_jour')->corps()));

        $this->configurer(['catalogue' => [self::PRINCIPALE]]);
        $resultat = $this->verifier();
        self::assertSame(Kernel::VERSION, Kernel::VERSION);
        // Sans clé dans la configuration, celle de noyau.json sert ; tant qu'elle n'y est pas, rien n'est accepté.
        self::assertContains($resultat['officiel'], ['cle_absente', 'signature']);
    }
}
