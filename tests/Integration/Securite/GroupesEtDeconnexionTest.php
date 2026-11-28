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
 * ACCEPTANCE_TESTS phase 25 — groupes transmis aux applications connectées
 * (SPECIFICATION.md §17.2) et fin d'accès par déconnexion « back-channel » (§17.1).
 */
final class GroupesEtDeconnexionTest extends PortailInstalle
{
    private const RETOUR = 'https://cloud.example.org/apps/user_oidc/code';

    private const DECONNEXION = 'https://cloud.example.org/apps/user_oidc/backchannel-logout/portail';

    private const VERIFICATEUR = 'un-verificateur-pkce-suffisamment-long-pour-la-rfc-7636-0123456789';

    private function admin(): Navigateur
    {
        $admin = $this->navigateur(ip: '192.0.2.40');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->oublierJeton();

        return $admin;
    }

    /** @return array{client_id: string, secret: string} */
    private function application(Navigateur $admin, string $nom = 'Nextcloud', string $role = 'contributeur', ?string $deconnexion = self::DECONNEXION): array
    {
        $page = $admin->post('/admin/applications', ['nom' => $nom, 'adresses' => self::RETOUR, 'deconnexion' => $deconnexion ?? '', 'role' => $role], pageDuFormulaire: '/admin/applications/nouvelle');
        self::assertSame(200, $page->statut(), $page->corps());
        preg_match('#client ID\)</dt><dd><code>([a-f0-9]{32})</code>#', $page->corps(), $id);
        preg_match('#client secret\)</dt><dd><code>([A-Za-z0-9_-]{43})</code>#', $page->corps(), $secret);

        return ['client_id' => $id[1], 'secret' => $secret[1]];
    }

    /**
     * Connexion complète à l'application, comme Nextcloud.
     *
     * @param array{client_id: string, secret: string} $app
     *
     * @return array<string, mixed> revendications du jeton d'identité
     */
    private function seConnecter(Navigateur $membre, array $app, string $portees = 'openid profile email groups'): array
    {
        $reponse = $membre->get('/oidc/autoriser?'.http_build_query([
            'response_type' => 'code', 'client_id' => $app['client_id'], 'redirect_uri' => self::RETOUR, 'scope' => $portees, 'state' => 'e',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::VERIFICATEUR, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ]));
        self::assertSame(302, $reponse->statut(), $reponse->corps());
        parse_str((string) parse_url((string) $reponse->entete('Location'), PHP_URL_QUERY), $parametres);
        $jetons = json_decode($this->navigateur(ip: '198.51.100.99')->post('/oidc/jeton', [
            'grant_type' => 'authorization_code', 'code' => $parametres['code'], 'redirect_uri' => self::RETOUR,
            'client_id' => $app['client_id'], 'client_secret' => $app['secret'], 'code_verifier' => self::VERIFICATEUR,
        ], avecJeton: false)->corps(), true);
        $jeton = (new Parser(new JoseEncoder()))->parse($jetons['id_token']);
        self::assertInstanceOf(Plain::class, $jeton);

        return $jeton->claims()->all() + ['access_token' => $jetons['access_token']];
    }

    private function membre(string $identifiant, Role $role): Navigateur
    {
        $this->creerCompte($identifiant, $role);
        $this->pdo->prepare('UPDATE utilisateurs SET doit_changer_mdp = 0 WHERE identifiant = ?')->execute([$identifiant]);
        $navigateur = $this->navigateur(ip: '198.51.100.'.random_int(10, 250));
        $navigateur->connecter($identifiant, self::MOT_DE_PASSE);
        $navigateur->oublierJeton();

        return $navigateur;
    }

    /** @return list<array{url: string, champs: array<string, string>}> */
    private function requetesSortantes(): array
    {
        $fichier = $this->racine->chemin.'/var/http-sortant.jsonl';
        if (!is_file($fichier)) {
            return [];
        }

        return array_map(static fn (string $l): array => json_decode($l, true), array_values(array_filter(explode("\n", (string) file_get_contents($fichier)))));
    }

    public function testGroupesTransmisAvecPrefixeEtGidStable(): void
    {
        $admin = $this->admin();
        $page = $admin->get('/admin/groupes');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('value="LET — "', $page->corps(), 'préfixe par défaut : initiales du nom du portail');
        self::assertStringContainsString('LET — Contributeurs', html_entity_decode($page->corps()));

        $app = $this->application($admin);
        $gestionnaire = $this->membre('gaelle', Role::Gestionnaire);
        $benevole = $this->membre('sophie', Role::Contributeur);

        $creation = $admin->post('/admin/groupes', ['nom' => 'Atelier', 'description' => 'Mécanique du samedi'], pageDuFormulaire: '/admin/groupes/nouveau');
        self::assertSame(303, $creation->statut(), $creation->corps());
        $id = (int) $this->pdo->query("SELECT id FROM groupes WHERE nom = 'Atelier'")->fetchColumn();
        $fiche = $admin->get('/admin/groupes/'.$id);
        self::assertSame(1, preg_match('/name="version" value="(\d+)"/', $fiche->corps(), $v));
        $admin->post('/admin/groupes/'.$id, ['nom' => 'Atelier', 'description' => '', 'actif' => '1', 'version' => $v[1], 'membres' => [(string) $this->idDe('gaelle')]]);
        self::assertSame([$this->idDe('gaelle')], array_map('intval', $this->pdo->query('SELECT utilisateur_id FROM groupes_membres')->fetchAll(\PDO::FETCH_COLUMN)));

        $claims = $this->seConnecter($gestionnaire, $app);
        self::assertSame([
            ['gid' => 'role-lecteur', 'displayName' => 'LET — Lecteurs'],
            ['gid' => 'role-contributeur', 'displayName' => 'LET — Contributeurs'],
            ['gid' => 'role-gestionnaire', 'displayName' => 'LET — Gestionnaires'],
            ['gid' => 'groupe-'.$id, 'displayName' => 'LET — Atelier'],
        ], $claims['groups']);
        self::assertSame(['gid' => 'role-contributeur', 'displayName' => 'LET — Contributeurs'], $this->seConnecter($benevole, $app)['groups'][1]);
        // Sans la portée « groups » : rien n'est transmis.
        self::assertArrayNotHasKey('groups', $this->seConnecter($benevole, $app, 'openid profile'));

        // Préfixe et nom changés : mêmes gid, nouveaux noms affichés (les conversations Talk suivent).
        self::assertSame(422, $admin->post('/admin/groupes/prefixe', ['prefixe' => '   '])->statut());
        $admin->post('/admin/groupes/prefixe', ['prefixe' => 'Léognan · ']);
        $fiche = $admin->get('/admin/groupes/'.$id);
        preg_match('/name="version" value="(\d+)"/', $fiche->corps(), $v);
        $admin->post('/admin/groupes/'.$id, ['nom' => 'Atelier vélo', 'actif' => '1', 'version' => $v[1], 'membres' => [(string) $this->idDe('gaelle')]]);
        $groupes = $this->seConnecter($gestionnaire, $app)['groups'];
        self::assertSame(['gid' => 'groupe-'.$id, 'displayName' => 'Léognan · Atelier vélo'], $groupes[3]);
        self::assertSame('Léognan · Lecteurs', $groupes[0]['displayName']);

        // Archivé : plus transmis, membres conservés.
        preg_match('/name="version" value="(\d+)"/', $admin->get('/admin/groupes/'.$id)->corps(), $v);
        $admin->post('/admin/groupes/'.$id, ['nom' => 'Atelier vélo', 'version' => $v[1], 'membres' => [(string) $this->idDe('gaelle')]]);
        self::assertCount(3, $this->seConnecter($gestionnaire, $app)['groups']);
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM groupes_membres')->fetchColumn());

        // userinfo renvoie les mêmes groupes.
        $claims = $this->seConnecter($gestionnaire, $app);
        $infos = json_decode($this->navigateur()->get('/oidc/utilisateur', ['Authorization' => 'Bearer '.$claims['access_token']])->corps(), true);
        self::assertSame($claims['groups'], $infos['groups']);
        self::assertSame(['creation', 'modification', 'membres'], array_slice($this->pdo->query("SELECT type_evenement FROM journal WHERE entite_type = 'core.groupe' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN), 0, 3));
    }

    public function testDesactivationDeconnecteDesApplicationsEtVideLesGroupes(): void
    {
        $admin = $this->admin();
        $nextcloud = $this->application($admin);
        $wiki = $this->application($admin, 'Wiki', 'contributeur', null);
        $sophie = $this->membre('sophie', Role::Contributeur);
        $claims = $this->seConnecter($sophie, $nextcloud);
        $this->seConnecter($sophie, $wiki);
        $this->pdo->exec("INSERT INTO groupes (nom, actif, version, cree_le, modifie_le) VALUES ('Bureau', 1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP())");
        $this->pdo->exec('INSERT INTO groupes_membres (groupe_id, utilisateur_id, ajoute_le) SELECT id, '.$this->idDe('sophie').', UTC_TIMESTAMP() FROM groupes');
        self::assertSame([], $this->requetesSortantes());

        $admin->get('/admin/utilisateurs/'.$this->idDe('sophie'));
        $admin->post('/admin/utilisateurs/'.$this->idDe('sophie').'/desactiver', []);
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM groupes_membres')->fetchColumn());

        // Une seule requête : le wiki n'a pas déclaré d'adresse de déconnexion.
        $requetes = $this->requetesSortantes();
        self::assertCount(1, $requetes);
        self::assertSame(self::DECONNEXION, $requetes[0]['url']);
        $jeton = (new Parser(new JoseEncoder()))->parse($requetes[0]['champs']['logout_token']);
        self::assertInstanceOf(Plain::class, $jeton);
        $jwks = json_decode($this->navigateur()->get('/oidc/cles')->corps(), true);
        self::assertTrue((new Validator())->validate($jeton, new SignedWith(new Sha256(), InMemory::plainText(Jwks::pem($jwks['keys'][0])))));
        self::assertSame('logout+jwt', $jeton->headers()->get('typ'));
        $c = $jeton->claims();
        self::assertSame('http://portail.test', $c->get('iss'));
        self::assertSame([$nextcloud['client_id']], $c->get('aud'));
        self::assertSame($claims['sub'], $c->get('sub'));
        self::assertSame(['http://schemas.openid.net/event/backchannel-logout' => []], $c->get('events'));
        self::assertNotEmpty($c->get('jti'));
        self::assertFalse($c->has('nonce'));
        self::assertLessThanOrEqual(120, $c->get('exp')->getTimestamp() - $c->get('iat')->getTimestamp());

        // Jetons révoqués : l'application ne lit plus rien.
        self::assertSame(401, $this->navigateur()->get('/oidc/utilisateur', ['Authorization' => 'Bearer '.$claims['access_token']])->statut());
    }

    public function testRoleAbaisseDeconnecteSeulementDesApplicationsQuIlNOuvrePlus(): void
    {
        $admin = $this->admin();
        $this->application($admin, 'Nextcloud', 'contributeur', self::DECONNEXION);
        $compta = $this->application($admin, 'Compta', 'gestionnaire', 'https://compta.example.org/deconnexion');
        $nextcloud = ['client_id' => (string) $this->pdo->query("SELECT client_id FROM applications_connectees WHERE nom = 'Nextcloud'")->fetchColumn()];
        $gaelle = $this->membre('gaelle', Role::Gestionnaire);
        $this->seConnecter($gaelle, $compta);
        self::assertNotEmpty($nextcloud['client_id']);

        $id = $this->idDe('gaelle');
        $fiche = $admin->get('/admin/utilisateurs/'.$id.'?edition=1');
        preg_match('/name="version" value="(\d+)"/', $fiche->corps(), $v);
        $admin->post('/admin/utilisateurs/'.$id, ['nom_affiche' => 'gaelle', 'email' => '', 'role' => 'contributeur', 'version' => $v[1]]);
        self::assertSame('contributeur', $this->pdo->query("SELECT role FROM utilisateurs WHERE id = $id")->fetchColumn());

        $requetes = $this->requetesSortantes();
        self::assertSame(['https://compta.example.org/deconnexion'], array_column($requetes, 'url'));

        // Fermer les sessions : déconnexion de toutes les applications où le compte s'est connecté.
        $admin->post('/admin/utilisateurs/'.$id.'/sessions', []);
        self::assertCount(2, $this->requetesSortantes());
    }

    public function testAdresseDeDeconnexionValidee(): void
    {
        $admin = $this->admin();
        $page = $admin->post('/admin/applications', ['nom' => 'X', 'adresses' => self::RETOUR, 'deconnexion' => 'javascript:alert(1)', 'role' => 'contributeur'], pageDuFormulaire: '/admin/applications/nouvelle');
        self::assertSame(422, $page->statut());
        self::assertStringContainsString('adresse de déconnexion doit être complète', html_entity_decode($page->corps(), ENT_QUOTES));
        $decouverte = json_decode($this->navigateur()->get('/.well-known/openid-configuration')->corps(), true);
        self::assertTrue($decouverte['backchannel_logout_supported']);
        self::assertContains('groups', $decouverte['scopes_supported']);
    }
}
