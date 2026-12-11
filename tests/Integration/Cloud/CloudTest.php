<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Cloud;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Cloud\Module as ModuleCloud;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/** CLD-02/03 — route privée, UI commune Launcher et parcours de plein écran. */
final class CloudTest extends PortailInstalle
{
    /** @return list<ModuleCloud> */
    protected function modulesInstalles(): array
    {
        return [new ModuleCloud()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCompte('contributeur', Role::Contributeur);
        $this->creerCompte('lecteur', Role::Lecteur);
    }

    private function connecte(string $identifiant): Navigateur
    {
        $navigateur = $this->navigateur();
        $navigateur->connecter($identifiant, self::MOT_DE_PASSE);

        return $navigateur;
    }

    public function testLaMaquetteEstPriveeEtAccessibleAvecLaPermissionCloud(): void
    {
        self::assertSame(302, $this->navigateur()->get('/cloud')->statut(), 'une personne non connectée est redirigée vers la connexion');

        $lecteur = $this->connecte('lecteur');
        self::assertSame(403, $lecteur->get('/cloud')->statut(), 'le rôle Lecteur ne reçoit pas cloud.acceder');
        self::assertStringNotContainsString('href="/cloud"', $lecteur->get('/')->corps(), 'le menu est filtré selon la permission');

        $contributeur = $this->connecte('contributeur');
        $page = $contributeur->get('/cloud');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('Hello World', $page->corps());
        self::assertStringContainsString('Mode Autoradio', $page->corps());
        self::assertStringContainsString('Retour au portail', $page->corps());
        self::assertStringContainsString('<dialog', $page->corps());
        self::assertStringContainsString('@import url("/assets/css/cloud/launcher-ui.css")', $page->corps());
        self::assertStringContainsString('id="cloud-dashboard"', $page->corps());
        self::assertStringContainsString('État du véhicule', $page->corps());
        self::assertSame(3, substr_count($page->corps(), 'Aucune source connectée'));
        self::assertStringContainsString('Aucune connexion directe au véhicule.', $page->corps());
        self::assertStringContainsString('requestFullscreen', $page->corps());

        $csp = (string) $page->entete('Content-Security-Policy');
        self::assertStringContainsString("'nonce-", $csp);
        self::assertMatchesRegularExpression('/<style nonce="[^"]+">/', $page->corps());
        self::assertMatchesRegularExpression('/<script nonce="[^"]+">/', $page->corps());
    }
}
