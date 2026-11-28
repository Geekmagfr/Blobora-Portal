<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Securite;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Tests\Support\PortailInstalle;

/** ACCEPTANCE_TESTS 3.1 à 3.6 — connexion, sessions, limitation, CSRF. */
final class ConnexionTest extends PortailInstalle
{
    public function testConnexionReussie(): void
    {
        $nav = $this->navigateur();
        $reponse = $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);

        self::assertSame(303, $reponse->statut());
        self::assertSame('/', $reponse->entete('Location'));
        self::assertArrayHasKey('pa_session', $nav->cookies);
        $accueil = $nav->get('/');
        self::assertSame(200, $accueil->statut());
        self::assertStringContainsString('Bonjour Eric', $accueil->corps());
        self::assertStringContainsString('Se déconnecter', $accueil->corps());
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM sessions WHERE revoquee_le IS NULL')->fetchColumn());
        self::assertNotNull($this->pdo->query("SELECT derniere_connexion_le FROM utilisateurs WHERE identifiant = 'eric'")->fetchColumn());
    }

    public function testLeJetonDeSessionNEstPasStockeEnClair(): void
    {
        $nav = $this->navigateur();
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);

        $stocke = (string) $this->pdo->query('SELECT jeton_hash FROM sessions')->fetchColumn();
        self::assertNotSame($nav->cookies['pa_session'], $stocke);
        self::assertSame(hash('sha256', $nav->cookies['pa_session']), $stocke);
    }

    public function testRetourVersLaPageDemandeeSansRedirectionOuverte(): void
    {
        $nav = $this->navigateur();
        self::assertSame('/connexion?retour=%2Fadmin%2Futilisateurs', $nav->get('/admin/utilisateurs')->entete('Location'));

        $nav->get('/connexion?retour=/admin/utilisateurs');
        $reponse = $nav->post('/connexion', ['identifiant' => self::ADMIN, 'mot_de_passe' => self::MOT_DE_PASSE, 'retour' => '/admin/utilisateurs']);
        self::assertSame('/admin/utilisateurs', $reponse->entete('Location'));

        foreach (['//pirate.example', 'https://pirate.example', '/\\pirate.example', 'javascript:alert(1)'] as $retour) {
            $autre = $this->navigateur();
            $autre->get('/connexion');
            self::assertSame('/', $autre->post('/connexion', ['identifiant' => self::ADMIN, 'mot_de_passe' => self::MOT_DE_PASSE, 'retour' => $retour])->entete('Location'), $retour);
        }
    }

    public function testMemeMessageEtMemeTempsQueLIdentifiantExisteOuNon(): void
    {
        $this->creerCompte('desactive', Role::Contributeur, false);
        $mesurer = function (string $identifiant): array {
            $durees = [];
            $corps = '';
            for ($i = 0; $i < 3; ++$i) {
                $nav = $this->navigateur(ip: '198.51.100.'.random_int(1, 250));
                $nav->get('/connexion');
                $debut = hrtime(true);
                $corps = $nav->post('/connexion', ['identifiant' => $identifiant, 'mot_de_passe' => 'mauvais mot de passe'])->corps();
                $durees[] = (hrtime(true) - $debut) / 1e6;
            }
            sort($durees);

            return [$durees[1], $corps];
        };

        [$tempsInconnu, $corpsInconnu] = $mesurer('inconnu');
        [$tempsConnu, $corpsConnu] = $mesurer(self::ADMIN);
        [, $corpsDesactive] = $mesurer('desactive');

        foreach ([$corpsInconnu, $corpsConnu, $corpsDesactive] as $corps) {
            self::assertStringContainsString('Identifiant ou mot de passe incorrect.', $corps);
        }
        self::assertLessThan(50, abs($tempsInconnu - $tempsConnu), sprintf('écart de %.1f ms', abs($tempsInconnu - $tempsConnu)));
    }

    public function testUnCompteDesactiveNePeutPasSeConnecter(): void
    {
        $this->creerCompte('sophie', Role::Contributeur, false);

        $reponse = $this->navigateur()->connecter('sophie', self::MOT_DE_PASSE);

        self::assertSame(422, $reponse->statut());
        self::assertStringContainsString('Identifiant ou mot de passe incorrect.', $reponse->corps());
    }

    public function testBlocageApresDixEchecs(): void
    {
        $attaquant = $this->navigateur(ip: '203.0.113.5');
        for ($i = 0; $i < 10; ++$i) {
            $attaquant->connecter(self::ADMIN, 'mauvais '.$i);
        }

        $bloque = $attaquant->connecter(self::ADMIN, self::MOT_DE_PASSE);
        self::assertSame(422, $bloque->statut());
        self::assertStringContainsString('Trop de tentatives', $bloque->corps());

        $ailleurs = $this->navigateur(ip: '198.51.100.7')->connecter(self::ADMIN, self::MOT_DE_PASSE);
        self::assertStringContainsString('Trop de tentatives', $ailleurs->corps(), 'le compteur de l\'identifiant vaut quelle que soit l\'IP');

        $this->creerCompte('sophie', Role::Contributeur);
        self::assertStringContainsString('Trop de tentatives', $attaquant->connecter('sophie', self::MOT_DE_PASSE)->corps(), 'l\'IP de l\'attaquant est bloquée');
        self::assertSame(303, $this->navigateur(ip: '198.51.100.8')->connecter('sophie', self::MOT_DE_PASSE)->statut(), 'un autre compte, d\'une autre IP, n\'est pas gêné');
    }

    public function testCookieDeSessionEtDeconnexionCoteServeur(): void
    {
        $nav = $this->navigateur();
        $reponse = $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $cookie = implode("\n", array_filter($reponse->cookies(), static fn (string $c): bool => str_starts_with($c, 'pa_session=')));
        self::assertStringContainsString('HttpOnly', $cookie);
        self::assertStringContainsString('SameSite=Lax', $cookie);
        self::assertStringContainsString('Path=/', $cookie);
        $jeton = $nav->cookies['pa_session'];

        $nav->get('/');
        $deconnexion = $nav->post('/deconnexion');
        self::assertSame('/connexion?deconnecte=1', $deconnexion->entete('Location'));
        self::assertArrayNotHasKey('pa_session', $nav->cookies);

        $rejeu = $this->navigateur();
        $rejeu->cookies['pa_session'] = $jeton;
        self::assertSame(302, $rejeu->get('/')->statut(), 'le cookie rejoué est refusé');
    }

    public function testDureeDeSession(): void
    {
        $nav = $this->navigateur();
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);

        // Défaut : illimitée, même après 400 jours d'inactivité.
        $this->pdo->exec('UPDATE sessions SET derniere_activite_le = UTC_TIMESTAMP() - INTERVAL 400 DAY');
        self::assertSame(200, $nav->get('/')->statut());
        $cookie = implode("\n", $nav->derniere?->cookies() ?? []);
        self::assertStringContainsString('pa_session=', $cookie, 'l\'activité prolonge le cookie');

        $this->pdo->exec("UPDATE parametres SET valeur = '\"12h\"' WHERE cle = 'session.duree'");
        $this->pdo->exec('UPDATE sessions SET derniere_activite_le = UTC_TIMESTAMP() - INTERVAL 11 HOUR');
        self::assertSame(200, $nav->get('/')->statut());
        $this->pdo->exec('UPDATE sessions SET derniere_activite_le = UTC_TIMESTAMP() - INTERVAL 13 HOUR');
        self::assertSame(302, $nav->get('/')->statut(), 'au-delà de 12 h d\'inactivité, reconnexion');
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM sessions WHERE revoquee_le IS NOT NULL')->fetchColumn());
    }

    public function testJetonAntiCsrfObligatoire(): void
    {
        $nav = $this->navigateur();
        $nav->get('/connexion');
        self::assertSame(403, $nav->post('/connexion', ['identifiant' => self::ADMIN, 'mot_de_passe' => self::MOT_DE_PASSE], false)->statut());
        self::assertSame(403, $nav->post('/connexion', ['identifiant' => self::ADMIN, 'mot_de_passe' => self::MOT_DE_PASSE, '_csrf' => str_repeat('0', 64)], false)->statut());

        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $nav->get('/');
        $anonymeJeton = $nav->cookies['pa_csrf'] ?? '';
        self::assertSame(403, $nav->post('/deconnexion', ['_csrf' => $anonymeJeton], false)->statut(), 'connecté, seul le jeton de session vaut');
        self::assertSame(303, $nav->post('/deconnexion', [], true)->statut());

        // En-tête X-CSRF-Token (htmx).
        $htmx = $this->navigateur();
        $htmx->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $htmx->get('/');
        $requete = \Blobora\Core\Kernel\Http\Request::creer('POST', '/deconnexion', [], ['X-CSRF-Token' => $htmx->jeton(), 'HX-Request' => 'true'], $htmx->cookies, ['REMOTE_ADDR' => '192.0.2.10']);
        self::assertSame(303, $htmx->kernel()->handle($requete)->statut());
    }

    public function testLesRoutesDEcritureRefusentGet(): void
    {
        $nav = $this->navigateur();
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);

        self::assertSame(405, $nav->get('/deconnexion')->statut());
        self::assertSame(405, $nav->get('/admin/utilisateurs/1/desactiver')->statut());
    }

    public function testUnChangementDeRolePrendEffetImmediatement(): void
    {
        $id = $this->creerCompte('chef', Role::Admin);
        $nav = $this->navigateur();
        $nav->connecter('chef', self::MOT_DE_PASSE);
        self::assertSame(200, $nav->get('/admin/utilisateurs')->statut());

        $this->pdo->exec("UPDATE utilisateurs SET role = 'contributeur' WHERE id = ".$id);

        self::assertSame(403, $nav->get('/admin/utilisateurs')->statut());
    }
}
