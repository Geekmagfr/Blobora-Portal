<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Noyau;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Kernel\Module\ModuleInterface;
use PortailAsso\Modules\Adherents\Module as ModuleAdherents;
use PortailAsso\Modules\Aide\Module as ModuleAide;
use PortailAsso\Modules\Caisse\Module as ModuleCaisse;
use PortailAsso\Modules\Stock\Module as ModuleStock;
use PortailAsso\Tests\Support\Navigateur;
use PortailAsso\Tests\Support\PortailInstalle;

/**
 * Phase 42 — page Paramètres → Modules en cartes (docs/specifications/modules.md §5 à §7) :
 * cartes, accès calculé, boutons, activation avec dépendances, désactivation en cascade,
 * présentation d'un module inactif.
 */
final class PageModulesTest extends PortailInstalle
{
    /** @return list<ModuleInterface> */
    protected function modulesInstalles(): array
    {
        return [new ModuleStock(), new ModuleCaisse(), new ModuleAdherents(), new ModuleAide()];
    }

    private function admin(): Navigateur
    {
        $admin = $this->navigateur();
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);

        return $admin;
    }

    /** @return list<string> */
    private function actifs(): array
    {
        return json_decode((string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'modules.actifs'")->fetchColumn(), true);
    }

    private static function carte(string $page, string $id): string
    {
        self::assertSame(1, preg_match('#<li class="module[^"]*" id="module-'.$id.'">.*?</li>\s*(?=<li class="module|</ul>)#s', $page, $m), 'carte '.$id);

        return $m[0];
    }

    public function testCartesDesModules(): void
    {
        $page = $this->admin()->get('/admin/parametres/modules')->corps();
        self::assertStringContainsString('Portail (noyau) — version', $page);

        $stock = self::carte($page, 'stock');
        foreach (['<svg class="icone-module"', 'Stock', 'Vélos, accessoires et pièces', 'href="https://geekmag.fr"', 'Eric Fourchon', 'Version '.(new ModuleStock())->version(),
            'Lecteurs et plus', 'Public', 'href="/espaces/stock"', 'href="/stock/referentiels"', 'href="/aide/stock"', 'href="/admin/parametres/modules/stock/desactiver"', 'Officiel', 'Actif'] as $attendu) {
            self::assertStringContainsString($attendu, $stock, $attendu);
        }
        $caisse = self::carte($page, 'caisse');
        self::assertStringContainsString('href="/admin/caisse"', $caisse, 'Configurer : route caisse.reglages');
        self::assertStringContainsString('Utilisé par : Adhérents', $caisse);
        self::assertStringContainsString('Nécessite :', self::carte($page, 'adherents'));
        self::assertStringNotContainsString('Public', $caisse);
    }

    public function testDesactivationEnCascadePuisReactivationAvecDependance(): void
    {
        $admin = $this->admin();
        $confirmation = $admin->get('/admin/parametres/modules/caisse/desactiver')->corps();
        self::assertStringContainsString('Adhérents dépend de Caisse : désactivé aussi.', $confirmation);
        self::assertStringContainsString('Désactiver les 2 modules', $confirmation);
        self::assertStringContainsString('Vos données sont conservées', $confirmation);
        self::assertStringContainsString('Encaisser', $confirmation, 'actions rapides qui disparaissent');

        self::assertSame(303, $admin->post('/admin/parametres/modules/caisse/desactiver', [], true, '/admin/parametres/modules/caisse/desactiver')->statut());
        self::assertSame(['aide', 'stock'], $this->actifs());
        self::assertSame(2, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE entite_type = 'module' AND type_evenement = 'module_desactive'")->fetchColumn());
        self::assertStringContainsString('2 module(s) désactivé(s)', $admin->get('/admin/parametres/modules')->corps());

        $inactifs = $admin->get('/admin/parametres/modules?filtre=inactifs')->corps();
        self::assertStringContainsString('id="module-caisse"', $inactifs);
        self::assertStringNotContainsString('id="module-stock"', $inactifs);

        $activation = $admin->get('/admin/parametres/modules/adherents/activer')->corps();
        self::assertStringContainsString('Adhérents a besoin de : Caisse. Ces modules seront activés aussi.', $activation);
        self::assertStringNotContainsString('ajoute des tables', $activation, 'tables déjà créées : pas de mise à jour à annoncer');
        $reponse = $admin->post('/admin/parametres/modules/adherents/activer', [], true, '/admin/parametres/modules/adherents/activer');
        self::assertSame('/admin/parametres/modules', $reponse->entete('Location'), 'réactivation sans passer par Mettre à jour');
        self::assertSame(['adherents', 'aide', 'caisse', 'stock'], $this->actifs());
    }

    public function testPresentationDUnModuleInactif(): void
    {
        $admin = $this->admin();
        $admin->get('/admin/parametres/modules/adherents/desactiver');
        $admin->post('/admin/parametres/modules/adherents/desactiver', [], true, '/admin/parametres/modules/adherents/desactiver');
        $carte = self::carte($admin->get('/admin/parametres/modules')->corps(), 'adherents');
        self::assertStringContainsString('href="/aide/adherents?depuis=modules"', $carte, 'documentation d\'un module inactif');
        self::assertStringNotContainsString('href="/espaces/adherents"', $carte, 'pas d\'Ouvrir');

        $presentation = $admin->get('/aide/adherents?depuis=modules');
        self::assertSame(200, $presentation->statut());
        self::assertStringContainsString('n&#039;est pas activé sur votre portail', $presentation->corps());
        self::assertStringContainsString('Le module a besoin de la', $presentation->corps(), 'article presentation.md');
        self::assertStringContainsString('href="/admin/parametres/modules/adherents/activer"', $presentation->corps());
        self::assertSame(404, $admin->get('/aide/adherents')->statut(), 'le centre d\'aide ignore toujours le module');

        $this->creerCompte('gisele', Role::Gestionnaire);
        $gestionnaire = $this->navigateur(ip: '192.0.2.60');
        $gestionnaire->connecter('gisele', self::MOT_DE_PASSE);
        self::assertSame(404, $gestionnaire->get('/aide/adherents?depuis=modules')->statut(), 'réservé à qui gère les modules');
        self::assertSame(403, $gestionnaire->get('/admin/parametres/modules')->statut());
        self::assertSame(403, $gestionnaire->post('/admin/parametres/modules/stock/desactiver', [], true, '/')->statut());
        self::assertContains('stock', $this->actifs());
    }

    public function testModuleInconnu(): void
    {
        self::assertSame(404, $this->admin()->get('/admin/parametres/modules/pirate/activer')->statut());
    }
}
