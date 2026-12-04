<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\MiseAJour;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\MiseAJour\Secours;
use Blobora\Tests\Support\BaseDeTest;
use Blobora\Tests\Support\PortailInstalle;

/** Écrans, droits et page de secours de la mise à jour (docs/specifications/mises-a-jour.md §8, §14, §15). */
final class EcransMiseAJourTest extends PortailInstalle
{
    public function testConfirmationReserveeALAdministrateur(): void
    {
        $this->creerCompte('gestion', Role::Gestionnaire);
        $gestion = $this->navigateur();
        $gestion->connecter('gestion', self::MOT_DE_PASSE);
        self::assertSame(403, $gestion->get('/admin/parametres/modules/mise-a-jour')->statut());

        $admin = $this->navigateur();
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $page = $admin->get('/admin/parametres/modules/mise-a-jour');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('Avant de commencer', $page->corps());
        self::assertStringContainsString('Aucune nouvelle version du portail', $page->corps());
        self::assertStringNotContainsString('Lancer la mise à jour', $page->corps(), 'rien à installer : pas de bouton');

        // Lancer sans version installable : refusé, même avec le bon mot de passe.
        $refus = $admin->post('/admin/parametres/modules/mise-a-jour', ['mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/parametres/modules/mise-a-jour');
        self::assertSame(422, $refus->statut());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM mises_a_jour')->fetchColumn());
    }

    public function testOngletDisponiblesEtPlanDInstallation(): void
    {
        $annonce = $this->pdo->prepare('INSERT INTO catalogue_versions (composant, source, version, noyau, nouveautes, archive, sha256, taille, officiel, nom, description, dependances, verifie_le) VALUES (?, \'officiel\', ?, ?, \'\', ?, ?, ?, 1, ?, ?, ?, UTC_TIMESTAMP())');
        $annonce->execute(['dons', '1.0.0', '>=1.0 <99', 'https://exemple.org/blobora-dons-1.0.0.zip', str_repeat('a', 64), 1000, 'Dons', 'Dons et reçus fiscaux.', '{"caisse": ">=1.0"}']);
        $annonce->execute(['caisse', '9.9.9', '>=1.0 <99', 'https://exemple.org/blobora-caisse-9.9.9.zip', str_repeat('b', 64), 1000, 'Caisse', 'Encaissements.', null]);
        $admin = $this->navigateur();
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);

        $onglet = $admin->get('/admin/parametres/modules?filtre=disponibles');
        self::assertSame(200, $onglet->statut());
        self::assertStringContainsString('Dons et reçus fiscaux.', $onglet->corps());
        self::assertStringContainsString('/admin/parametres/modules/mise-a-jour?composants=dons', $onglet->corps());

        $plan = $admin->get('/admin/parametres/modules/mise-a-jour?composants=dons');
        self::assertSame(200, $plan->statut());
        self::assertStringContainsString('Installer un module', $plan->corps());
        self::assertStringContainsString('nouveau, version 1.0.0', $plan->corps());
        self::assertStringContainsString('nécessaire au module demandé', $plan->corps(), 'Caisse ajoutée comme dépendance');
        self::assertStringContainsString('name="composants" value="dons"', $plan->corps());
    }

    public function testLAvancementExigeLeJetonDeLOperation(): void
    {
        $navigateur = $this->navigateur();
        self::assertSame(400, $navigateur->postScript('/mise-a-jour/operation', ['operation' => '00000000-0000-4000-8000-000000000000'], [])->statut(), 'en-tête de la page exigé');
        $sansJeton = $navigateur->postScript('/mise-a-jour/operation', ['operation' => '00000000-0000-4000-8000-000000000000'], ['X-Blobora-Mise-A-Jour' => '1']);
        self::assertSame(403, $sansJeton->statut());
        self::assertSame('echec', json_decode($sansJeton->corps(), true)['statut']);
    }

    public function testMaintenancePendantUneOperation(): void
    {
        $uuid = '11111111-2222-4333-8444-555555555555';
        Secours::ecrireJson($this->racine->chemin.'/var/maintenance.json', ['uuid' => $uuid]);
        $page = $this->navigateur()->get('/connexion');
        self::assertSame(503, $page->statut());
        self::assertStringContainsString('/mise-a-jour/secours', $page->corps());
        self::assertStringContainsString($uuid, $page->corps());
        self::assertSame(200, $this->navigateur()->get('/sante')->statut(), 'supervision toujours servie');
        unlink($this->racine->chemin.'/var/maintenance.json');
        self::assertSame(200, $this->navigateur()->get('/connexion')->statut());
    }

    public function testPageDeSecours(): void
    {
        $racine = $this->racine->chemin;
        $uuid = '11111111-2222-4333-8444-555555555555';
        $dossier = $racine.'/var/mises-a-jour/'.$uuid;
        $jeton = 'jeton-de-test';
        Secours::ecrireJson($racine.'/var/mises-a-jour/en-cours.json', ['uuid' => $uuid]);
        Secours::ecrireJson($dossier.'/etat.json', ['format' => 1, 'uuid' => $uuid, 'statut' => 'en_cours', 'etape' => 'sauvegarder', 'jeton' => hash('sha256', $jeton),
            'formulaire' => 'f', 'plan' => ['core' => ['avant' => '1.19.0', 'apres' => '9.0.0']], 'entrees' => [], 'base_modifiee' => false, 'erreur' => null]);
        Secours::ecrireJson($racine.'/var/maintenance.json', ['uuid' => $uuid]);
        file_put_contents($racine.'/var/config.php', '<?php return '.var_export(['db' => BaseDeTest::configDb()], true).';');
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_COOKIE = [];
        $_POST = [];

        // Sans être reconnu : formulaire d'identification d'un administrateur.
        self::assertStringContainsString('identifiez-vous', $this->secours($racine));
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['identifiant' => self::ADMIN, 'mot_de_passe' => 'faux'];
        self::assertStringContainsString('incorrect', $this->secours($racine));

        // Navigateur qui a lancé l'opération : il peut l'annuler.
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_POST = [];
        $_COOKIE = [Secours::COOKIE_OPERATION => $jeton];
        self::assertStringContainsString('Annuler la mise à jour', $this->secours($racine));
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['action' => 'annuler', 'formulaire' => 'f'];
        self::assertStringContainsString('revenu à l&#039;état d&#039;avant', $this->secours($racine));
        self::assertFileDoesNotExist($racine.'/var/maintenance.json', 'le portail sort de maintenance');
        self::assertFileDoesNotExist($racine.'/var/mises-a-jour/en-cours.json');
        self::assertSame('annulee', Secours::lireJson($dossier.'/etat.json')['statut'] ?? null);
        $_COOKIE = [];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
    }

    private function secours(string $racine): string
    {
        ob_start();
        Secours::executer($racine);

        return (string) ob_get_clean();
    }
}
