<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Noyau;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Aide\Module as ModuleAide;
use Blobora\Modules\Stock\Module as ModuleStock;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/**
 * Phase 45 — noyau neutre et vocabulaire adaptable (SPECIFICATION.md §17 bis, ADR 0039) :
 * un module associatif apporte « bénévole » ; sans lui, le portail dit « contributeur » ;
 * l'administrateur peut choisir ses propres mots (Paramètres › Vocabulaire).
 */
final class VocabulaireTest extends PortailInstalle
{
    protected function modulesInstalles(): array
    {
        return [new ModuleStock(), new ModuleAide()];
    }

    /** @param list<\Blobora\Core\Kernel\Module\ModuleInterface>|null $modules */
    private function connecter(string $identifiant, Role $role, string $ip, ?array $modules = null): Navigateur
    {
        $nav = $this->navigateur($modules, $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);

        return $nav;
    }

    public function testLeVocabulaireSuitLesModulesPuisLeChoixDeLAdministrateur(): void
    {
        $this->creerCompte('bernard', Role::Contributeur);
        self::assertSame('contributeur', $this->pdo->query("SELECT role FROM utilisateurs WHERE identifiant = 'bernard'")->fetchColumn(), 'identifiant neutre en base');

        // Stock actif : le rôle s'affiche « Bénévole », dans l'interface comme dans l'aide.
        $bernard = $this->connecter('bernard', Role::Contributeur, '192.0.2.61');
        self::assertStringContainsString('· Bénévole', html_entity_decode($bernard->get('/')->corps()));
        $roles = html_entity_decode($bernard->get('/aide/core/compte/roles')->corps());
        self::assertStringContainsString('<td>Bénévole</td>', $roles);
        self::assertStringNotContainsString('[[', $roles, 'aucun jeton visible');

        // Page Vocabulaire : terme en vigueur et origine.
        $admin = $this->connecter(self::ADMIN, Role::Admin, '192.0.2.62');
        $page = html_entity_decode($admin->get('/admin/parametres/vocabulaire')->corps());
        self::assertStringContainsString('En ce moment : bénévole · bénévoles · un bénévole', $page);
        self::assertStringContainsString('(proposé par Stock)', $page);
        self::assertStringContainsString('bénévole · membre', html_entity_decode($admin->get('/admin/parametres')->corps()), 'valeur du sommaire');

        // Choix refusé (champ vide, balise) puis accepté.
        $refus = $admin->post('/admin/parametres/vocabulaire', ['vocabulaire' => [
            'contributeur' => ['mode' => 'perso', 'singulier' => '', 'pluriel' => '<b>parents</b>', 'un' => 'un parent'],
            'personne' => ['mode' => 'auto'],
        ]], true, '/admin/parametres/vocabulaire');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('Indiquez ce mot.', $refus->corps());
        $envoi = $admin->post('/admin/parametres/vocabulaire', ['vocabulaire' => [
            'contributeur' => ['mode' => 'perso', 'singulier' => 'parent', 'pluriel' => 'parents', 'un' => 'un parent'],
            'personne' => ['mode' => 'perso', 'singulier' => 'proche', 'pluriel' => 'proches', 'un' => 'un proche'],
        ]], true, '/admin/parametres/vocabulaire');
        self::assertSame(303, $envoi->statut());
        self::assertStringContainsString('· Parent', html_entity_decode($bernard->get('/')->corps()));
        self::assertStringContainsString('<td>Parent</td>', html_entity_decode($bernard->get('/aide/core/compte/roles')->corps()), 'l\'aide est recompilée avec le nouveau mot');
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE champ = 'vocabulaire.contributeur'")->fetchColumn(), 'choix journalisé');

        // Retour à l'automatique : le mot du module revient.
        $admin->post('/admin/parametres/vocabulaire', ['vocabulaire' => ['contributeur' => ['mode' => 'auto'], 'personne' => ['mode' => 'auto']]], true, '/admin/parametres/vocabulaire');
        self::assertStringContainsString('· Bénévole', html_entity_decode($bernard->get('/')->corps()));

        // Réservé à l'administrateur.
        self::assertSame(403, $bernard->get('/admin/parametres/vocabulaire')->statut());
        self::assertSame(403, $bernard->post('/admin/parametres/vocabulaire', ['vocabulaire' => []], true, '/')->statut());
    }

    public function testSansModuleAssociatifLeNoyauResteNeutre(): void
    {
        $this->creerCompte('bernard', Role::Contributeur);
        $bernard = $this->connecter('bernard', Role::Contributeur, '192.0.2.63', [new ModuleAide()]);
        $accueil = html_entity_decode($bernard->get('/')->corps());
        self::assertStringContainsString('· Contributeur', $accueil);
        self::assertStringNotContainsString('énévole', $accueil);
    }
}
