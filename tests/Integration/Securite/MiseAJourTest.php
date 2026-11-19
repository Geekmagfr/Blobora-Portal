<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Securite;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Tests\Support\PortailInstalle;

/** ACCEPTANCE_TESTS 3.12 — écran de mise à jour avec réauthentification. */
final class MiseAJourTest extends PortailInstalle
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->racine->ajouterMigration('0099_essai_web.sql', 'CREATE TABLE essai_web (id INT);');
    }

    public function testPendantLaMaintenanceSeulEcranDeMiseAJourEstServi(): void
    {
        $nav = $this->navigateur();
        self::assertSame(503, $nav->get('/')->statut());
        self::assertSame(503, $nav->get('/connexion')->statut());
        $page = $nav->get('/mise-a-jour');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('1 mise(s) à jour', $page->corps());
        self::assertStringNotContainsString('essai web', $page->corps(), 'sans authentification, seul le nombre est affiché');
    }

    public function testIdentificationRefuseeHorsAdministrateur(): void
    {
        $this->creerCompte('chef', Role::Gestionnaire);
        $nav = $this->navigateur();
        $nav->get('/mise-a-jour');

        self::assertSame(422, $nav->post('/mise-a-jour', ['identifiant' => self::ADMIN, 'mot_de_passe' => 'faux'], true, '/mise-a-jour')->statut());
        self::assertSame(422, $nav->post('/mise-a-jour', ['identifiant' => 'chef', 'mot_de_passe' => self::MOT_DE_PASSE], true, '/mise-a-jour')->statut());
        self::assertSame(403, $nav->post('/mise-a-jour', ['identifiant' => self::ADMIN, 'mot_de_passe' => self::MOT_DE_PASSE], false)->statut(), 'jeton anti-CSRF exigé');
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'essai_web'")->fetchColumn());
    }

    public function testLAdministrateurAppliqueLaMiseAJour(): void
    {
        $nav = $this->navigateur();
        $nav->get('/mise-a-jour');

        $resultat = $nav->post('/mise-a-jour', ['identifiant' => self::ADMIN, 'mot_de_passe' => self::MOT_DE_PASSE], true, '/mise-a-jour');

        self::assertSame(200, $resultat->statut());
        self::assertStringContainsString('Mise à jour terminée', $resultat->corps());
        self::assertStringContainsString('core/0099 essai web', $resultat->corps());
        self::assertSame(200, $nav->get('/connexion')->statut(), 'le portail sort de maintenance');
        self::assertStringContainsString('aucune mise à jour', $nav->get('/mise-a-jour')->corps());
        self::assertStringContainsString('Mise à jour lancée depuis le web par eric', implode('', $this->racine->logs()));
    }
}
