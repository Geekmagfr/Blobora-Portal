<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Aide;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Modules\Aide\Module as ModuleAide;
use PortailAsso\Modules\Stock\Module as ModuleStock;
use PortailAsso\Tests\Support\Navigateur;
use PortailAsso\Tests\Support\PortailInstalle;

/**
 * ACCEPTANCE_TESTS phase 36 — module Aide, lot 1 (modules/aide/SPECIFICATION.md §9) :
 * bouton Aide de l'écran, centre d'aide, filtrage par module et par rôle.
 */
final class AideTest extends PortailInstalle
{
    protected function modulesInstalles(): array
    {
        return [new ModuleStock(), new ModuleAide()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCompte('bernard', Role::Benevole);
        $this->creerCompte('lea', Role::Lecteur);
    }

    private function connecte(string $identifiant, string $ip): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);

        return $nav;
    }

    /** @param list<string> $modules */
    private function activer(array $modules): void
    {
        $this->pdo->prepare("UPDATE parametres SET valeur = ? WHERE cle = 'modules.actifs'")->execute([json_encode($modules)]);
    }

    public function testLeBoutonAideOuvreLArticleDeLEcranEnDeuxGestes(): void
    {
        $bernard = $this->connecte('bernard', '192.0.2.120');

        $liste = $bernard->get('/prets/nouveau');
        self::assertSame(200, $liste->statut());
        self::assertStringContainsString('href="/aide/stock/prets/preter" data-aide-panneau="/aide/panneau?route=stock.prets.nouveau&amp;composant=stock"', $liste->corps());
        self::assertStringContainsString('<dialog class="aide-panneau"', $liste->corps());
        self::assertStringContainsString('<a class="navigation__lien" href="/aide">', $liste->corps(), 'centre d\'aide dans le menu latéral');
        self::assertStringContainsString('<a class="navigation__lien" href="/aide">', $bernard->get('/menu')->corps(), 'et dans « Plus » sur téléphone');
        self::assertStringContainsString('href="/aide" aria-current="page"', $bernard->get('/aide')->corps());

        $panneau = $bernard->get('/aide/panneau?route=stock.prets.nouveau&composant=stock');
        self::assertSame(200, $panneau->statut());
        self::assertStringContainsString('Prêter un ou plusieurs objets', $panneau->corps());
        self::assertStringNotContainsString('<html', $panneau->corps(), 'fragment, sans gabarit de page');

        $article = $bernard->get('/aide/stock/prets/preter');
        self::assertSame(200, $article->statut());
        self::assertStringContainsString('<h1 id="aide-article-titre">Prêter un ou plusieurs objets</h1>', $article->corps());
        self::assertStringContainsString('href="/prets/nouveau"', $article->corps(), 'Ouvrir l\'écran concerné');
    }

    public function testUnEcranSansArticleDedieMeneALAideDeSonComposant(): void
    {
        $bernard = $this->connecte('bernard', '192.0.2.121');

        self::assertStringContainsString('data-aide-panneau="/aide/panneau?route=core.espace&amp;composant=core"', $bernard->get('/espaces/stock')->corps());
        $panneau = $bernard->get('/aide/panneau?route=inconnue&composant=stock')->corps();
        self::assertStringContainsString('Stock et atelier', $panneau);
        self::assertStringContainsString('/aide/stock/prets/preter', $panneau);
    }

    public function testCentreDAideFiltreParRole(): void
    {
        $lea = $this->connecte('lea', '192.0.2.122');
        $centre = $lea->get('/aide');
        self::assertSame(200, $centre->statut());
        self::assertStringContainsString('Stock et atelier', $centre->corps());
        self::assertStringContainsString('Bien démarrer', $centre->corps());
        self::assertSame(404, $lea->get('/aide/stock/prets/preter')->statut(), 'réservé aux bénévoles');
        self::assertSame(404, $lea->get('/aide/core/administration/utilisateurs')->statut(), 'réservé aux administrateurs');
        self::assertSame(200, $lea->get('/aide/stock/prets/suivre')->statut());
        self::assertStringNotContainsString('/aide/stock/prets/preter', $lea->get('/aide/stock')->corps(), 'ni listé ni proposé');

        $admin = $this->connecte(self::ADMIN, '192.0.2.123');
        self::assertSame(200, $admin->get('/aide/core/administration/utilisateurs')->statut());
        self::assertSame(404, $admin->get('/aide/stock/inexistant')->statut());
    }

    public function testUnModuleDecocheNeLaissePasDAide(): void
    {
        $admin = $this->connecte(self::ADMIN, '192.0.2.124');
        self::assertSame(200, $admin->get('/aide/stock/prets/preter')->statut());
        $roles = $admin->get('/aide/core/compte/roles')->corps();
        self::assertStringContainsString('<a href="/aide/stock/prets/preter">Prêter un ou plusieurs objets</a>', $roles);
        self::assertStringContainsString('ou Encaisser.', $roles, 'Caisse inactive : lien rendu comme simple texte');
        self::assertStringNotContainsString('aide:', $roles);
        self::assertStringNotContainsString('Adhérer maintenant', $admin->get('/aide/stock/prets/preter')->corps(), 'paragraphe « si-module adherents » masqué');

        $this->activer(['aide']);
        $admin = $this->connecte(self::ADMIN, '192.0.2.125');
        self::assertSame(404, $admin->get('/aide/stock/prets/preter')->statut());
        self::assertSame(404, $admin->get('/aide/stock')->statut());
        self::assertStringNotContainsString('Stock et atelier', $admin->get('/aide')->corps());
        $roles = $admin->get('/aide/core/compte/roles')->corps();
        self::assertStringNotContainsString('/aide/stock/', $roles, 'aucun lien mort');
        self::assertStringContainsString('par exemple Prêter un ou plusieurs objets ou Encaisser.', $roles);

        $this->activer(['stock', 'aide']);
        $admin = $this->connecte(self::ADMIN, '192.0.2.126');
        self::assertSame(200, $admin->get('/aide/stock/prets/preter')->statut(), 'réactivé : l\'aide revient telle quelle');
    }

    public function testModuleAideDecocheAucunBoutonAucuneErreur(): void
    {
        $this->activer(['stock']);
        $bernard = $this->connecte('bernard', '192.0.2.127');

        $page = $bernard->get('/objets');
        self::assertSame(200, $page->statut());
        self::assertStringNotContainsString('data-aide-panneau', $page->corps());
        self::assertStringNotContainsString('aide-panneau', $page->corps());
        self::assertStringNotContainsString('href="/aide"', $page->corps(), 'pas d\'entrée de menu');
        self::assertStringNotContainsString('href="/aide"', $bernard->get('/menu')->corps());
        self::assertSame(404, $bernard->get('/aide')->statut());
    }

    public function testSansConnexionPasDAide(): void
    {
        $visiteur = $this->navigateur(ip: '192.0.2.128');

        self::assertStringNotContainsString('data-aide-panneau', $visiteur->get('/connexion')->corps());
        self::assertNotSame(200, $visiteur->get('/aide')->statut());
    }
}
