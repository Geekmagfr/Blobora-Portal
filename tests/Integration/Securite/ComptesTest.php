<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Securite;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/** ACCEPTANCE_TESTS 3.8, 3.9 — administration des comptes. */
final class ComptesTest extends PortailInstalle
{
    private function admin(): Navigateur
    {
        $nav = $this->navigateur();
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $nav->get('/admin/utilisateurs');

        return $nav;
    }

    public function testCreationAvecMotDePasseProvisoirePuisChangementImpose(): void
    {
        $admin = $this->admin();
        $creation = $admin->post('/admin/utilisateurs', [
            'identifiant' => 'sophie',
            'nom_affiche' => 'Sophie',
            'email' => 'Sophie@Example.org',
            'role' => 'contributeur',
            'mot_de_passe' => 'provisoire 2026 !',
            'confirmation' => 'provisoire 2026 !',
        ]);
        self::assertSame(303, $creation->statut());
        $id = $this->idDe('sophie');
        self::assertSame('/admin/utilisateurs/'.$id, $creation->entete('Location'));
        $fiche = $admin->get('/admin/utilisateurs/'.$id);
        self::assertStringContainsString('Compte créé.', $fiche->corps());
        self::assertSame('sophie@example.org', $this->pdo->query('SELECT email FROM utilisateurs WHERE id = '.$id)->fetchColumn());

        $sophie = $this->navigateur(ip: '192.0.2.20');
        self::assertSame('/mot-de-passe', $sophie->connecter('sophie', 'provisoire 2026 !')->entete('Location'));
        self::assertSame('/mot-de-passe', $sophie->get('/')->entete('Location'), 'toute page mène au changement imposé');
        self::assertSame(403, $sophie->post('/admin/utilisateurs', [], true, '/mot-de-passe')->statut());
        $page = $sophie->get('/mot-de-passe');
        self::assertStringContainsString('mot de passe provisoire', $page->corps());
        self::assertStringNotContainsString('href="/admin', $page->corps(), 'pas de menu tant que le mot de passe n\'est pas changé');

        $court = $sophie->post('/mot-de-passe', ['actuel' => 'provisoire 2026 !', 'nouveau' => 'court', 'confirmation' => 'court']);
        self::assertSame(422, $court->statut());
        self::assertStringContainsString('au moins 12 caractères', $court->corps());
        $identique = $sophie->post('/mot-de-passe', ['actuel' => 'provisoire 2026 !', 'nouveau' => 'provisoire 2026 !', 'confirmation' => 'provisoire 2026 !']);
        self::assertStringContainsString('différent de l&#039;actuel', $identique->corps());

        self::assertSame(303, $sophie->post('/mot-de-passe', ['actuel' => 'provisoire 2026 !', 'nouveau' => 'mon vélo est vert', 'confirmation' => 'mon vélo est vert'])->statut());
        self::assertSame(200, $sophie->get('/')->statut());
        self::assertSame(0, (int) $this->pdo->query('SELECT doit_changer_mdp FROM utilisateurs WHERE id = '.$id)->fetchColumn());
    }

    public function testValidationALaCreation(): void
    {
        $this->creerCompte('pris', Role::Lecteur);
        $reponse = $this->admin()->post('/admin/utilisateurs', [
            'identifiant' => 'pris',
            'email' => 'pas-une-adresse',
            'role' => 'superadmin',
            'mot_de_passe' => 'court',
            'confirmation' => 'court',
        ]);

        self::assertSame(422, $reponse->statut());
        foreach (['déjà utilisé', 'Adresse e-mail invalide', 'Rôle inconnu', 'au moins 12 caractères'] as $message) {
            self::assertStringContainsString($message, $reponse->corps());
        }
        self::assertStringNotContainsString('value="court"', $reponse->corps(), 'mot de passe jamais réaffiché');
    }

    public function testModificationAvecVerrouillageOptimiste(): void
    {
        $id = $this->creerCompte('sophie', Role::Contributeur);
        $premier = $this->admin();
        $second = $this->admin();
        $premier->get('/admin/utilisateurs/'.$id.'?edition=1');
        $second->get('/admin/utilisateurs/'.$id.'?edition=1');
        $version = (int) $this->pdo->query('SELECT version FROM utilisateurs WHERE id = '.$id)->fetchColumn();

        $ok = $premier->post('/admin/utilisateurs/'.$id, ['nom_affiche' => 'Sophie M.', 'email' => '', 'role' => 'gestionnaire', 'version' => (string) $version]);
        self::assertSame(303, $ok->statut());
        self::assertSame('gestionnaire', $this->pdo->query('SELECT role FROM utilisateurs WHERE id = '.$id)->fetchColumn());

        $conflit = $second->post('/admin/utilisateurs/'.$id, ['nom_affiche' => 'Autre', 'email' => '', 'role' => 'lecteur', 'version' => (string) $version]);
        self::assertSame(409, $conflit->statut());
        self::assertStringContainsString('modifié par quelqu&#039;un d&#039;autre', $conflit->corps());
        self::assertSame('Sophie M.', $this->pdo->query('SELECT nom_affiche FROM utilisateurs WHERE id = '.$id)->fetchColumn(), 'rien n\'est écrasé');
    }

    public function testDesactivationFermeLesSessionsEtInterditLaConnexion(): void
    {
        $id = $this->creerCompte('sophie', Role::Contributeur);
        $sophie = $this->navigateur(ip: '192.0.2.20');
        $sophie->connecter('sophie', self::MOT_DE_PASSE);
        self::assertSame(200, $sophie->get('/')->statut());

        $admin = $this->admin();
        $admin->get('/admin/utilisateurs/'.$id);
        self::assertSame(303, $admin->post('/admin/utilisateurs/'.$id.'/desactiver')->statut());

        self::assertSame(302, $sophie->get('/')->statut(), 'déconnectée immédiatement');
        self::assertSame(422, $this->navigateur(ip: '192.0.2.21')->connecter('sophie', self::MOT_DE_PASSE)->statut());

        $admin->post('/admin/utilisateurs/'.$id.'/reactiver');
        self::assertSame(303, $this->navigateur(ip: '192.0.2.22')->connecter('sophie', self::MOT_DE_PASSE)->statut());
    }

    public function testMotDePasseProvisoireParLAdministrateur(): void
    {
        $id = $this->creerCompte('sophie', Role::Contributeur);
        $sophie = $this->navigateur(ip: '192.0.2.20');
        $sophie->connecter('sophie', self::MOT_DE_PASSE);

        $admin = $this->admin();
        $admin->get('/admin/utilisateurs/'.$id);
        self::assertSame(303, $admin->post('/admin/utilisateurs/'.$id.'/mot-de-passe', ['mot_de_passe' => 'nouveau provisoire', 'confirmation' => 'nouveau provisoire'])->statut());

        self::assertSame(302, $sophie->get('/')->statut(), 'ses appareils sont déconnectés');
        self::assertSame('/mot-de-passe', $this->navigateur(ip: '192.0.2.21')->connecter('sophie', 'nouveau provisoire')->entete('Location'));
    }

    public function testFermerToutesLesSessions(): void
    {
        $id = $this->creerCompte('sophie', Role::Contributeur);
        $telephone = $this->navigateur(ip: '192.0.2.20');
        $telephone->connecter('sophie', self::MOT_DE_PASSE);
        $atelier = $this->navigateur(ip: '192.0.2.21');
        $atelier->connecter('sophie', self::MOT_DE_PASSE);

        $admin = $this->admin();
        $admin->get('/admin/utilisateurs/'.$id);
        $admin->post('/admin/utilisateurs/'.$id.'/sessions');

        self::assertStringContainsString('2 appareil(s) déconnecté(s).', $admin->get('/admin/utilisateurs/'.$id)->corps());
        self::assertSame(302, $telephone->get('/')->statut());
        self::assertSame(302, $atelier->get('/')->statut());
    }

    public function testAnonymisationAvecConfirmation(): void
    {
        $id = $this->creerCompte('sophie', Role::Contributeur);
        $admin = $this->admin();
        $admin->get('/admin/utilisateurs/'.$id);

        $admin->post('/admin/utilisateurs/'.$id.'/anonymiser', ['confirmation' => 'oui']);
        self::assertSame('sophie', $this->pdo->query('SELECT identifiant FROM utilisateurs WHERE id = '.$id)->fetchColumn(), 'sans la confirmation exacte, rien n\'est fait');

        $admin->post('/admin/utilisateurs/'.$id.'/anonymiser', ['confirmation' => 'ANONYMISER']);
        $ligne = $this->pdo->query('SELECT identifiant, nom_affiche, email, actif, anonymise_le FROM utilisateurs WHERE id = '.$id)->fetch(\PDO::FETCH_ASSOC);
        self::assertIsArray($ligne);
        self::assertSame('anonyme-'.$id, $ligne['identifiant']);
        self::assertSame('Utilisateur supprimé #'.$id, $ligne['nom_affiche']);
        self::assertNull($ligne['email']);
        self::assertSame(0, (int) $ligne['actif']);
        self::assertNotNull($ligne['anonymise_le']);
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM utilisateurs WHERE id = '.$id)->fetchColumn(), 'jamais de DELETE');
        self::assertSame(422, $this->navigateur(ip: '192.0.2.30')->connecter('anonyme-'.$id, self::MOT_DE_PASSE)->statut());
        self::assertSame(422, $this->navigateur(ip: '192.0.2.31')->connecter('sophie', self::MOT_DE_PASSE)->statut());
    }

    public function testLeDernierAdministrateurEstProtege(): void
    {
        $admin = $this->admin();
        $moi = $this->idDe(self::ADMIN);
        $admin->get('/admin/utilisateurs/'.$moi);
        $version = (string) $this->pdo->query('SELECT version FROM utilisateurs WHERE id = '.$moi)->fetchColumn();

        $retrograde = $admin->post('/admin/utilisateurs/'.$moi, ['nom_affiche' => 'Eric', 'email' => '', 'role' => 'contributeur', 'version' => $version]);
        self::assertSame(422, $retrograde->statut());
        self::assertStringContainsString('dernier administrateur actif', $retrograde->corps());
        self::assertSame('admin', $this->pdo->query('SELECT role FROM utilisateurs WHERE id = '.$moi)->fetchColumn());

        $admin->post('/admin/utilisateurs/'.$moi.'/desactiver');
        $admin->post('/admin/utilisateurs/'.$moi.'/anonymiser', ['confirmation' => 'ANONYMISER']);
        self::assertSame(1, (int) $this->pdo->query('SELECT actif FROM utilisateurs WHERE id = '.$moi)->fetchColumn(), 'on ne se désactive pas soi-même');
        self::assertNull($this->pdo->query('SELECT anonymise_le FROM utilisateurs WHERE id = '.$moi)->fetchColumn());

        // Avec un second administrateur, la rétrogradation devient possible.
        $this->creerCompte('adjoint', Role::Admin);
        self::assertSame(303, $admin->post('/admin/utilisateurs/'.$moi, ['nom_affiche' => 'Eric', 'email' => '', 'role' => 'gestionnaire', 'version' => $version])->statut());
    }

    public function testLaNavigationDependDuRole(): void
    {
        $this->creerCompte('benevole', Role::Contributeur);
        $benevole = $this->navigateur(ip: '192.0.2.40');
        $benevole->connecter('benevole', self::MOT_DE_PASSE);
        $page = $benevole->get('/')->corps();
        self::assertStringNotContainsString('href="/admin"', $page, 'pas d\'Administration pour un bénévole');
        self::assertStringContainsString('Contributeur', $page, 'sans module associatif : vocabulaire neutre');
        self::assertSame(403, $benevole->get('/admin')->statut());

        // Administration regroupée (ADR 0026) : un lien dans la navigation, les réglages sur la page.
        $admin = $this->admin();
        self::assertStringContainsString('href="/admin"', $admin->get('/')->corps());
        $administration = $admin->get('/admin')->corps();
        self::assertStringContainsString('href="/admin/utilisateurs"', $administration);
        self::assertStringContainsString('href="/admin/parametres"', $administration);
    }

    public function testParametresDeSession(): void
    {
        $admin = $this->admin();
        $page = $admin->get('/admin/parametres/connexion');
        self::assertStringContainsString('Jamais (rester connecté)', $page->corps());

        self::assertSame(422, $admin->post('/admin/parametres/connexion', ['session_duree' => '3ans'])->statut());
        self::assertSame(303, $admin->post('/admin/parametres/connexion', ['session_duree' => '7j'])->statut());
        self::assertSame('"7j"', $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'session.duree'")->fetchColumn());
        self::assertSame($this->idDe(self::ADMIN), (int) $this->pdo->query("SELECT modifie_par FROM parametres WHERE cle = 'session.duree'")->fetchColumn());
    }
}
