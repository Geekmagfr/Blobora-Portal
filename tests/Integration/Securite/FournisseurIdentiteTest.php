<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Securite;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Tests\Support\Jwks;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\Token\Plain;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Validator;

/**
 * ACCEPTANCE_TESTS phase 24 — fournisseur d'identité OpenID Connect
 * (SPECIFICATION.md §17.1, ADR 0023) : flux complet comme le ferait Nextcloud
 * (user_oidc), puis chaque règle de sécurité séparément.
 */
final class FournisseurIdentiteTest extends PortailInstalle
{
    private const RETOUR = 'https://cloud.example.org/apps/user_oidc/code';

    private const VERIFICATEUR = 'un-verificateur-pkce-suffisamment-long-pour-la-rfc-7636-0123456789';

    /** @return array{client_id: string, secret: string} */
    private function creerApplication(Navigateur $admin, string $nom = 'Nextcloud', string $role = 'contributeur', string $adresses = self::RETOUR): array
    {
        $page = $admin->post('/admin/applications', ['nom' => $nom, 'adresses' => $adresses, 'role' => $role], pageDuFormulaire: '/admin/applications/nouvelle');
        self::assertSame(200, $page->statut(), $page->corps());
        self::assertSame(1, preg_match('#client ID\)</dt><dd><code>([a-f0-9]{32})</code>#', $page->corps(), $id));
        self::assertSame(1, preg_match('#client secret\)</dt><dd><code>([A-Za-z0-9_-]{43})</code>#', $page->corps(), $secret));

        return ['client_id' => $id[1], 'secret' => $secret[1]];
    }

    private function admin(): Navigateur
    {
        $admin = $this->navigateur(ip: '192.0.2.40');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->oublierJeton();

        return $admin;
    }

    /** @param array<string, string> $surcharges */
    private static function demande(string $clientId, array $surcharges = []): string
    {
        return '/oidc/autoriser?'.http_build_query($surcharges + [
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => self::RETOUR,
            'scope' => 'openid profile email',
            'state' => 'etat-123',
            'nonce' => 'nonce-456',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::VERIFICATEUR, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
    }

    /** Suit la demande d'autorisation jusqu'au code renvoyé à l'application. */
    private static function code(Navigateur $membre, string $demande): string
    {
        $reponse = $membre->get($demande);
        self::assertSame(302, $reponse->statut(), $reponse->corps());
        $lieu = (string) $reponse->entete('Location');
        self::assertStringStartsWith(self::RETOUR.'?', $lieu);
        parse_str((string) parse_url($lieu, PHP_URL_QUERY), $parametres);
        self::assertSame('etat-123', $parametres['state'] ?? null);
        self::assertIsString($parametres['code'] ?? null);

        return $parametres['code'];
    }

    /**
     * @param array{client_id: string, secret: string} $app
     * @param array<string, string> $surcharges
     *
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function echanger(array $app, string $code, array $surcharges = []): array
    {
        $reponse = $this->navigateur(ip: '198.51.100.99')->post('/oidc/jeton', $surcharges + [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => self::RETOUR,
            'client_id' => $app['client_id'],
            'client_secret' => $app['secret'],
            'code_verifier' => self::VERIFICATEUR,
        ], avecJeton: false);

        return [$reponse->statut(), (array) json_decode($reponse->corps(), true)];
    }

    public function testFluxCompletCommeNextcloud(): void
    {
        $app = $this->creerApplication($this->admin());
        $idSophie = $this->creerCompte('sophie', Role::Contributeur);
        $this->pdo->exec("UPDATE utilisateurs SET email = 'sophie@example.org', nom_affiche = 'Sophie Martin' WHERE identifiant = 'sophie'");

        // Découverte et clés publiques, sans connexion.
        $visiteur = $this->navigateur(ip: '198.51.100.5');
        $decouverte = json_decode($visiteur->get('/.well-known/openid-configuration')->corps(), true);
        self::assertSame('http://portail.test', $decouverte['issuer']);
        self::assertSame('http://portail.test/oidc/autoriser', $decouverte['authorization_endpoint']);
        self::assertSame(['S256'], $decouverte['code_challenge_methods_supported']);
        self::assertSame(['code'], $decouverte['response_types_supported']);
        $jwks = json_decode($visiteur->get('/oidc/cles')->corps(), true);
        self::assertCount(1, $jwks['keys']);
        self::assertSame(['RSA', 'sig', 'RS256'], [$jwks['keys'][0]['kty'], $jwks['keys'][0]['use'], $jwks['keys'][0]['alg']]);

        // Non connecté : écran de connexion du portail, puis retour à la demande.
        $membre = $this->navigateur(ip: '198.51.100.6');
        $demande = self::demande($app['client_id']);
        $versConnexion = $membre->get($demande);
        self::assertSame(302, $versConnexion->statut());
        self::assertSame('/connexion?retour='.rawurlencode($demande), $versConnexion->entete('Location'));
        $formulaire = $membre->get((string) $versConnexion->entete('Location'));
        self::assertStringContainsString("form-action 'self' https://cloud.example.org;", (string) $formulaire->entete('Content-Security-Policy'));
        self::assertNull($formulaire->entete(\Blobora\Core\Kernel\Http\SecurityHeadersMiddleware::FORM_ACTION));
        $connexion = $membre->post('/connexion', ['identifiant' => 'sophie', 'mot_de_passe' => self::MOT_DE_PASSE, 'retour' => $demande]);
        self::assertSame($demande, $connexion->entete('Location'));
        $this->pdo->exec("UPDATE utilisateurs SET doit_changer_mdp = 0 WHERE identifiant = 'sophie'");

        [$statut, $jetons] = $this->echanger($app, self::code($membre, $demande));
        self::assertSame(200, $statut, json_encode($jetons));
        self::assertSame('Bearer', $jetons['token_type']);
        self::assertArrayNotHasKey('refresh_token', $jetons);

        // Jeton d'identité : signé par la clé publiée, émetteur, destinataire, nonce, informations du compte.
        $idToken = (new Parser(new JoseEncoder()))->parse($jetons['id_token']);
        self::assertInstanceOf(Plain::class, $idToken);
        self::assertSame($jwks['keys'][0]['kid'], $idToken->headers()->get('kid'));
        self::assertTrue((new Validator())->validate($idToken, new SignedWith(new Sha256(), InMemory::plainText(Jwks::pem($jwks['keys'][0])))));
        $claims = $idToken->claims();
        self::assertSame('http://portail.test', $claims->get('iss'));
        self::assertSame([$app['client_id']], $claims->get('aud'));
        self::assertSame('nonce-456', $claims->get('nonce'));
        self::assertSame('Sophie Martin', $claims->get('name'));
        self::assertSame('sophie@example.org', $claims->get('email'));
        $sub = (string) $claims->get('sub');
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $sub);
        // Ni le numéro interne ni l'identifiant de connexion : une empreinte HMAC, propre à l'application.
        self::assertNotContains($sub, [(string) $idSophie, 'sophie']);
        self::assertNotSame(hash('sha256', (string) $idSophie), $sub);
        $duree = $claims->get('exp')->getTimestamp() - $claims->get('iat')->getTimestamp();
        self::assertSame(600, $duree);

        // userinfo : même « sub », sur présentation du jeton d'accès.
        $infos = $visiteur->get('/oidc/utilisateur', ['Authorization' => 'Bearer '.$jetons['access_token']]);
        self::assertSame(200, $infos->statut(), $infos->corps());
        self::assertSame(['sub' => $sub, 'name' => 'Sophie Martin', 'email' => 'sophie@example.org', 'email_verified' => false], json_decode($infos->corps(), true));
        self::assertSame(401, $visiteur->get('/oidc/utilisateur')->statut());
        self::assertSame(401, $visiteur->get('/oidc/utilisateur', ['Authorization' => 'Bearer faux'])->statut());

        // Compte désactivé depuis : le jeton ne sert plus.
        $this->pdo->exec("UPDATE utilisateurs SET actif = 0 WHERE identifiant = 'sophie'");
        self::assertSame(401, $visiteur->get('/oidc/utilisateur', ['Authorization' => 'Bearer '.$jetons['access_token']])->statut());
    }

    public function testCodeAUsageUniqueEtDeCourteDuree(): void
    {
        $app = $this->creerApplication($this->admin());
        $this->creerCompte('sophie', Role::Contributeur);
        $membre = $this->navigateur(ip: '198.51.100.6');
        $this->pdo->exec("UPDATE utilisateurs SET doit_changer_mdp = 0 WHERE identifiant = 'sophie'");
        $membre->connecter('sophie', self::MOT_DE_PASSE);

        $code = self::code($membre, self::demande($app['client_id']));
        self::assertSame(200, $this->echanger($app, $code)[0]);
        [$statut, $erreur] = $this->echanger($app, $code);
        self::assertSame(400, $statut);
        self::assertSame('invalid_grant', $erreur['error']);

        $expire = self::code($membre, self::demande($app['client_id']));
        $this->pdo->exec('UPDATE oidc_codes SET expire_le = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE revoque = 0');
        self::assertSame('invalid_grant', $this->echanger($app, $expire)[1]['error']);
    }

    public function testPkceObligatoireEtVerifie(): void
    {
        $app = $this->creerApplication($this->admin());
        $this->creerCompte('sophie', Role::Contributeur);
        $this->pdo->exec("UPDATE utilisateurs SET doit_changer_mdp = 0 WHERE identifiant = 'sophie'");
        $membre = $this->navigateur(ip: '198.51.100.6');
        $membre->connecter('sophie', self::MOT_DE_PASSE);

        foreach ([['code_challenge' => ''], ['code_challenge_method' => 'plain']] as $surcharge) {
            $refus = $membre->get(self::demande($app['client_id'], $surcharge));
            self::assertSame(302, $refus->statut());
            self::assertStringStartsWith(self::RETOUR.'?error=invalid_request', (string) $refus->entete('Location'));
            self::assertStringContainsString('state=etat-123', (string) $refus->entete('Location'));
        }

        $code = self::code($membre, self::demande($app['client_id']));
        [$statut, $erreur] = $this->echanger($app, $code, ['code_verifier' => str_repeat('x', 64)]);
        self::assertSame(400, $statut);
        self::assertSame('invalid_grant', $erreur['error']);
        [$statut] = $this->echanger($app, self::code($membre, self::demande($app['client_id'])), ['code_verifier' => '']);
        self::assertSame(400, $statut);
    }

    public function testDemandesInconnuesJamaisRedirigees(): void
    {
        $app = $this->creerApplication($this->admin());
        $membre = $this->navigateur(ip: '198.51.100.6');

        foreach ([
            ['redirect_uri' => self::RETOUR.'x'],
            ['redirect_uri' => 'https://cloud.example.org/apps/user_oidc/code/'],
            ['redirect_uri' => 'https://pirate.example.net/apps/user_oidc/code'],
            ['client_id' => str_repeat('0', 32)],
        ] as $surcharge) {
            $reponse = $membre->get(self::demande($app['client_id'], $surcharge));
            self::assertSame(400, $reponse->statut());
            self::assertNull($reponse->entete('Location'));
            self::assertStringContainsString('ne vient pas d&#039;une application connectée', $reponse->corps());
        }
    }

    public function testDiagnosticDeLAdresseDeRetourPourLAdministrateur(): void
    {
        $admin = $this->admin();
        $app = $this->creerApplication($admin);
        $recue = 'https://cloud.example.org/index.php/apps/user_oidc/code';

        $page = $admin->get(self::demande($app['client_id'], ['redirect_uri' => $recue]));
        self::assertSame(400, $page->statut());
        self::assertNull($page->entete('Location'));
        $corps = html_entity_decode($page->corps(), \ENT_QUOTES);
        self::assertStringContainsString('Diagnostic pour l\'administrateur', $corps);
        self::assertStringContainsString('<code>'.$recue.'</code>', $corps);
        self::assertStringContainsString('Paramètres → Applications connectées → Nextcloud → Adresses de retour autorisées', $corps);
        self::assertStringContainsString('Chemin : reçu « /index.php/apps/user_oidc/code », autorisé « /apps/user_oidc/code »', $corps);
        self::assertStringNotContainsString('Domaine : reçu', $corps);
        // Aucun formulaire : l'administrateur recopie lui-même l'adresse (pas d'ajout d'un clic depuis un lien).
        self::assertStringNotContainsString('<form method="post" action="/admin/applications', $corps);

        $inconnue = html_entity_decode($admin->get(self::demande(str_repeat('a', 32)))->corps(), \ENT_QUOTES);
        self::assertStringContainsString('Aucune application connectée ne porte l\'identifiant « '.str_repeat('a', 32).' »', $inconnue);
        $http = html_entity_decode($admin->get(self::demande($app['client_id'], ['redirect_uri' => 'https://cloud.example.org/code#x']))->corps(), \ENT_QUOTES);
        self::assertStringContainsString('ne peut pas être autorisée telle quelle', $http);

        // Bénévole connecté : message seul ; visiteur : invitation à se connecter, rien d'autre.
        $this->creerCompte('sophie', Role::Contributeur);
        $this->pdo->exec("UPDATE utilisateurs SET doit_changer_mdp = 0 WHERE identifiant = 'sophie'");
        $membre = $this->navigateur(ip: '198.51.100.6');
        $membre->connecter('sophie', self::MOT_DE_PASSE);
        $vue = $membre->get(self::demande($app['client_id'], ['redirect_uri' => $recue]))->corps();
        self::assertStringNotContainsString('Diagnostic', $vue);
        self::assertStringNotContainsString('index.php/apps/user_oidc', $vue);
        $anonyme = $this->navigateur(ip: '198.51.100.7')->get(self::demande($app['client_id'], ['redirect_uri' => $recue]))->corps();
        self::assertStringNotContainsString('index.php/apps/user_oidc', $anonyme);
        self::assertStringContainsString('Administrateur ? Connectez-vous au portail', html_entity_decode($anonyme, \ENT_QUOTES));
    }

    public function testRoleNonAutoriseEtApplicationSuspendue(): void
    {
        $admin = $this->admin();
        $app = $this->creerApplication($admin);
        $this->creerCompte('lea', Role::Lecteur);
        $this->pdo->exec("UPDATE utilisateurs SET doit_changer_mdp = 0 WHERE identifiant = 'lea'");
        $lectrice = $this->navigateur(ip: '198.51.100.7');
        $lectrice->connecter('lea', self::MOT_DE_PASSE);

        $refus = $lectrice->get(self::demande($app['client_id']));
        self::assertSame(403, $refus->statut());
        self::assertNull($refus->entete('Location'));
        self::assertStringContainsString('ne donne pas accès à « Nextcloud »', $refus->corps());

        // Suspendue : plus aucune demande acceptée, même de l'administrateur.
        $id = (int) $this->pdo->query('SELECT id FROM applications_connectees')->fetchColumn();
        $fiche = $admin->get('/admin/applications/'.$id);
        self::assertSame(1, preg_match('/name="version" value="(\d+)"/', $fiche->corps(), $version));
        $admin->post('/admin/applications/'.$id, ['nom' => 'Nextcloud', 'adresses' => self::RETOUR, 'role' => 'contributeur', 'version' => $version[1]], pageDuFormulaire: '/admin/applications/'.$id);
        self::assertSame(0, (int) $this->pdo->query('SELECT active FROM applications_connectees')->fetchColumn());
        self::assertSame(400, $admin->get(self::demande($app['client_id']))->statut());
        self::assertSame('invalid_client', $this->echanger($app, 'peu-importe')[1]['error']);
    }

    public function testSecretMontreUneFoisHacheEtRenouvele(): void
    {
        $admin = $this->admin();
        $app = $this->creerApplication($admin);
        $empreinte = (string) $this->pdo->query('SELECT secret_hash FROM applications_connectees')->fetchColumn();
        self::assertTrue(password_verify($app['secret'], $empreinte));
        $id = (int) $this->pdo->query('SELECT id FROM applications_connectees')->fetchColumn();
        self::assertStringNotContainsString($app['secret'], $admin->get('/admin/applications/'.$id)->corps());
        self::assertStringNotContainsString($app['secret'], $admin->get('/admin/applications')->corps());
        self::assertStringNotContainsString($app['secret'], (string) json_encode($this->pdo->query('SELECT * FROM journal')->fetchAll()));

        // Mauvais secret : refus, même message que pour une application inconnue.
        [$statut, $erreur] = $this->echanger(['client_id' => $app['client_id'], 'secret' => 'faux'], 'peu-importe');
        self::assertSame([401, 'invalid_client'], [$statut, $erreur['error']]);

        $page = $admin->post('/admin/applications/'.$id.'/secret', ['confirmer' => '1'], pageDuFormulaire: '/admin/applications/'.$id);
        self::assertSame(1, preg_match('#client secret\)</dt><dd><code>([A-Za-z0-9_-]{43})</code>#', $page->corps(), $nouveau));
        self::assertNotSame($app['secret'], $nouveau[1]);
        self::assertSame('invalid_client', $this->echanger($app, 'peu-importe')[1]['error']);
        self::assertSame(['creation', 'secret_renouvele'], $this->pdo->query("SELECT type_evenement FROM journal WHERE entite_type = 'core.application' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testAdressesDeRetourValideesEtSujetDifferentParApplication(): void
    {
        $admin = $this->admin();
        foreach (['', 'cloud.example.org/code', 'https://cloud.example.org/code#ancre', 'https://moi:secret@cloud.example.org/code', 'javascript:alert(1)'] as $adresse) {
            $page = $admin->post('/admin/applications', ['nom' => 'Essai', 'adresses' => $adresse, 'role' => 'contributeur'], pageDuFormulaire: '/admin/applications/nouvelle');
            self::assertSame(422, $page->statut(), $adresse);
        }
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM applications_connectees')->fetchColumn());

        $un = $this->creerApplication($admin, 'Nextcloud');
        $deux = $this->creerApplication($admin, 'Wiki');
        $this->creerCompte('sophie', Role::Contributeur);
        $this->pdo->exec("UPDATE utilisateurs SET doit_changer_mdp = 0 WHERE identifiant = 'sophie'");
        $membre = $this->navigateur(ip: '198.51.100.6');
        $membre->connecter('sophie', self::MOT_DE_PASSE);
        $subs = [];
        foreach ([$un, $deux] as $app) {
            $jetons = $this->echanger($app, self::code($membre, self::demande($app['client_id'])))[1];
            $jeton = (new Parser(new JoseEncoder()))->parse($jetons['id_token']);
            self::assertInstanceOf(Plain::class, $jeton);
            $subs[] = $jeton->claims()->get('sub');
        }
        self::assertNotSame($subs[0], $subs[1]);
    }

    public function testSuppressionDefinitiveSeulementApresSuspension(): void
    {
        $admin = $this->admin();
        $app = $this->creerApplication($admin);
        $this->creerCompte('sophie', Role::Contributeur);
        $this->pdo->exec("UPDATE utilisateurs SET doit_changer_mdp = 0 WHERE identifiant = 'sophie'");
        $membre = $this->navigateur(ip: '198.51.100.6');
        $membre->connecter('sophie', self::MOT_DE_PASSE);
        self::assertSame(200, $this->echanger($app, self::code($membre, self::demande($app['client_id'])))[0]);
        $id = (int) $this->pdo->query('SELECT id FROM applications_connectees')->fetchColumn();

        // Active : refus, le bouton n'est pas proposé.
        $fiche = $admin->get('/admin/applications/'.$id)->corps();
        self::assertStringNotContainsString('/supprimer"', $fiche);
        $admin->post('/admin/applications/'.$id.'/supprimer', ['confirmer' => '1']);
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM applications_connectees')->fetchColumn());

        // Suspendue, sans confirmation : refus ; avec : supprimée, et tout ce qui la concerne avec elle.
        preg_match('/name="version" value="(\d+)"/', $fiche, $v);
        $admin->post('/admin/applications/'.$id, ['nom' => 'Nextcloud', 'adresses' => self::RETOUR, 'role' => 'contributeur', 'version' => $v[1]]);
        self::assertStringContainsString('action="/admin/applications/'.$id.'/supprimer"', $admin->get('/admin/applications/'.$id)->corps());
        $admin->post('/admin/applications/'.$id.'/supprimer', []);
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM applications_connectees')->fetchColumn());
        self::assertSame(303, $admin->post('/admin/applications/'.$id.'/supprimer', ['confirmer' => '1'])->statut());
        foreach (['applications_connectees', 'oidc_codes', 'oidc_jetons', 'applications_comptes'] as $table) {
            self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn(), $table);
        }
        self::assertSame(404, $admin->get('/admin/applications/'.$id)->statut());
        $trace = $this->pdo->query("SELECT entite_code, contexte FROM journal WHERE entite_type = 'core.application' AND type_evenement = 'suppression'")->fetch();
        self::assertSame('Nextcloud', $trace['entite_code']);
        self::assertSame(['client_id' => $app['client_id'], 'comptes_connectes' => 1], json_decode((string) $trace['contexte'], true));
        self::assertSame('invalid_client', $this->echanger($app, 'peu-importe')[1]['error']);
    }

    public function testCleDeSignatureChiffreeEnBase(): void
    {
        $this->navigateur(ip: '198.51.100.5')->get('/oidc/cles');
        $privee = (string) $this->pdo->query('SELECT cle_privee FROM oidc_cles')->fetchColumn();
        self::assertStringStartsWith('v1:', $privee);
        self::assertStringNotContainsString('PRIVATE KEY', $privee);
    }
}
