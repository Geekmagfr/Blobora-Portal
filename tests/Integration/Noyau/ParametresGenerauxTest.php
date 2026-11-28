<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Noyau;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Taches\Planificateur;
use PortailAsso\Tests\Support\Navigateur;
use PortailAsso\Tests\Support\PortailInstalle;

/**
 * Phase 39 — refonte des Paramètres généraux (docs/specifications/parametres-generaux.md) :
 * sommaire en tuiles avec la valeur actuelle, une sous-page par sujet qui n'écrit que ses
 * réglages, tâches automatiques dans Maintenance (cartes, comptes rendus rédigés, « À regarder »).
 */
final class ParametresGenerauxTest extends PortailInstalle
{
    private function admin(): Navigateur
    {
        $nav = $this->navigateur(ip: '192.0.2.239');
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);

        return $nav;
    }

    private function kernel(): Kernel
    {
        $kernel = $this->navigateur()->kernel();
        $kernel->demarrer();

        return $kernel;
    }

    private function connecter(string $identifiant, Role $role, string $ip): Navigateur
    {
        $this->creerCompte($identifiant, $role);
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);

        return $nav;
    }

    public function testSommaireEnTuilesAvecValeursActuelles(): void
    {
        $page = $this->admin()->get('/admin/parametres');
        self::assertSame(200, $page->statut());
        $corps = $page->corps();
        self::assertStringContainsString('<h1>Paramètres généraux</h1>', $corps, 'même titre que le fil d\'Ariane');
        foreach (['association', 'donnees', 'connexion', 'exports', 'modules'] as $sousPage) {
            self::assertStringContainsString('href="/admin/parametres/'.$sousPage.'"', $corps);
        }
        self::assertStringContainsString('Jamais (rester connecté)', $corps, 'valeur actuelle de la connexion');
        self::assertStringContainsString('Point-virgule (;)', $corps, 'valeur actuelle des exports');
        self::assertStringContainsString('Corbeille : 30 jours · personnes : 3 ans', $corps);
        self::assertStringNotContainsString('href="/admin/demo"', $corps, 'plus de liens en double avec la page Administration');
        self::assertStringNotContainsString('name="association"', $corps, 'aucun formulaire sur le sommaire');
    }

    public function testChaqueSousPageNEnregistreQueSesReglages(): void
    {
        $admin = $this->admin();
        $page = $admin->get('/admin/parametres/connexion');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('<span aria-current="page">Connexion</span>', $page->corps(), 'fil d\'Ariane : Paramètres généraux › Connexion');
        self::assertStringContainsString('href="/admin/parametres"', $page->corps(), 'retour au sommaire');
        $avant = $this->pdo->query("SELECT cle, valeur FROM parametres WHERE cle IN ('association.nom', 'export.separateur_csv', 'corbeille.retention_jours')")->fetchAll(\PDO::FETCH_KEY_PAIR);

        $reponse = $admin->post('/admin/parametres/connexion', ['session_duree' => '12h', 'association' => 'Pirate', 'separateur_csv' => 'virgule'], true, '/admin/parametres/connexion');
        self::assertSame(303, $reponse->statut());
        self::assertSame('/admin/parametres', $reponse->entete('Location'));
        self::assertSame('"12h"', $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'session.duree'")->fetchColumn());
        $apres = $this->pdo->query("SELECT cle, valeur FROM parametres WHERE cle IN ('association.nom', 'export.separateur_csv', 'corbeille.retention_jours')")->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertSame($avant, $apres, 'les champs des autres pages sont ignorés');
        self::assertStringContainsString('Après 12 heures', $admin->get('/admin/parametres')->corps());

        // Données et confidentialité : tableau des durées, une liste par qualité, étiquette complète.
        $donnees = $admin->get('/admin/parametres/donnees')->corps();
        self::assertStringContainsString('class="tableau tableau--conservation"', $donnees);
        self::assertStringContainsString('aria-label="Durée de conservation — Adhérent"', $donnees);
        self::assertSame(422, $admin->post('/admin/parametres/donnees', ['retention_corbeille' => '12'], true, '/admin/parametres/donnees')->statut());

        // Les sous-pages sont réservées aux administrateurs.
        $gestionnaire = $this->connecter('gaston', Role::Gestionnaire, '192.0.2.238');
        foreach (['/admin/parametres/association', '/admin/parametres/donnees', '/admin/parametres/modules'] as $url) {
            self::assertSame(403, $gestionnaire->get($url)->statut(), $url);
        }
    }

    public function testTachesEnCartesDansMaintenanceAvecAttention(): void
    {
        $admin = $this->admin();
        // Un fichier orphelin sur le disque : la vérification quotidienne demande une action.
        $dossier = $this->racine->chemin.'/var/uploads/2026/01';
        @mkdir($dossier, 0777, true);
        file_put_contents($dossier.'/oublie.jpg', 'x');
        $this->pdo->exec('DELETE FROM taches_executions');
        $this->kernel()->conteneur()->get(Planificateur::class)->executer('admin', true);
        self::assertSame('attention', $this->pdo->query("SELECT resultat FROM taches_executions WHERE nom = 'core.maintenance'")->fetchColumn());

        $page = $admin->get('/admin/maintenance')->corps();
        self::assertStringContainsString('class="tache tache--attention"', $page);
        self::assertStringContainsString('À regarder', $page);
        self::assertStringContainsString('1 fichier qui ne sert plus à rien attend sa suppression.', $page);
        self::assertStringContainsString('<span aria-hidden="true">🔧</span> Vérifications quotidiennes', $page);
        self::assertStringContainsString('lancé à la main', $page);
        self::assertStringContainsString('<details class="technique"', $page, 'détail pour l\'hébergeur replié');
        self::assertStringNotContainsString('<table', substr($page, (int) strpos($page, 'id="taches"')), 'plus de tableau des exécutions');

        $sommaire = $admin->get('/admin/parametres')->corps();
        self::assertStringContainsString('une tâche demande votre attention', $sommaire);

        // Une tâche « à regarder » a réussi : elle n'est pas relancée avant son intervalle.
        $planificateur = $this->kernel()->conteneur()->get(Planificateur::class);
        foreach ($planificateur->taches() as $tache) {
            if ('core.maintenance' === $tache->nom()) {
                self::assertFalse($planificateur->estDue($tache));
            }
        }
    }
}
