<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Securite;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Tests\Fixtures\ModuleTest\Module as ModuleEssai;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/**
 * CORE-53 — profils d'application connectée fournis par les modules (ADR 0049) :
 * application proposée par un module, validée par l'administrateur, groupes au
 * format du profil ; sans profil ou module désactivé, comportement d'avant.
 */
final class ProfilsApplicationsTest extends PortailInstalle
{
    private const WIKI = 'https://wiki.example.org';

    private const RETOUR = self::WIKI.'/oidc/callback';

    private const VERIFICATEUR = 'un-verificateur-pkce-suffisamment-long-pour-la-rfc-7636-0123456789';

    protected function modulesInstalles(): array
    {
        return [new ModuleEssai()];
    }

    private function admin(): Navigateur
    {
        $admin = $this->navigateur(ip: '192.0.2.40');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->oublierJeton();

        return $admin;
    }

    /** @return array{client_id: string, secret: string, page: string} */
    private function creerDepuisProfil(Navigateur $admin): array
    {
        $page = $admin->post('/admin/applications/proposee', ['profil' => 'essai.wiki', 'adresse' => self::WIKI.'/', 'nom' => 'Wiki de l\'atelier', 'role' => 'contributeur', 'retour' => '/admin/essai'],
            pageDuFormulaire: '/admin/applications/proposee?profil=essai.wiki');
        self::assertSame(200, $page->statut(), $page->corps());
        self::assertSame(1, preg_match('#client ID\)</dt><dd><code>([a-f0-9]{32})</code>#', $page->corps(), $id));
        self::assertSame(1, preg_match('#client secret\)</dt><dd><code>([A-Za-z0-9_-]{43})</code>#', $page->corps(), $secret));

        return ['client_id' => $id[1], 'secret' => $secret[1], 'page' => $page->corps()];
    }

    /**
     * Flux complet avec la portée « groups » ; rend les groupes du jeton d'identité et de userinfo.
     *
     * @param ?list<\Blobora\Core\Kernel\Module\ModuleInterface> $modules
     *
     * @return list<mixed>
     */
    private function groupesTransmis(string $clientId, string $secret, string $retour, ?array $modules = null): array
    {
        $membre = $this->navigateur($modules, '198.51.100.6');
        $membre->connecter('sophie', self::MOT_DE_PASSE);
        $demande = '/oidc/autoriser?'.http_build_query([
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => $retour, 'scope' => 'openid profile groups',
            'state' => 'etat', 'nonce' => 'n', 'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::VERIFICATEUR, true)), '+/', '-_'), '='),
        ]);
        $reponse = $membre->get($demande);
        self::assertSame(302, $reponse->statut(), $reponse->corps());
        parse_str((string) parse_url((string) $reponse->entete('Location'), PHP_URL_QUERY), $parametres);
        $echange = $this->navigateur($modules, '198.51.100.99')->post('/oidc/jeton', ['grant_type' => 'authorization_code', 'code' => (string) $parametres['code'],
            'redirect_uri' => $retour, 'client_id' => $clientId, 'client_secret' => $secret, 'code_verifier' => self::VERIFICATEUR], avecJeton: false);
        self::assertSame(200, $echange->statut(), $echange->corps());
        $jetons = json_decode($echange->corps(), true);
        $charge = json_decode((string) base64_decode(strtr(explode('.', $jetons['id_token'])[1], '-_', '+/')), true);
        $infos = json_decode($this->navigateur($modules, '198.51.100.7')->get('/oidc/utilisateur', ['Authorization' => 'Bearer '.$jetons['access_token']])->corps(), true);
        self::assertSame($charge['groups'], $infos['groups'], 'même forme dans le jeton et userinfo');

        return $charge['groups'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCompte('sophie', Role::Contributeur);
        $this->creerCompte('lea', Role::Lecteur);
        $this->pdo->exec('UPDATE utilisateurs SET doit_changer_mdp = 0');
        $this->pdo->exec("INSERT INTO parametres (cle, valeur) VALUES ('identite.prefixe_groupes', '\"LET — \"') ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)");
    }

    public function testRecapitulatifPuisCreationValideeParLAdministrateur(): void
    {
        $admin = $this->admin();
        $recap = $admin->get('/admin/applications/proposee?profil=essai.wiki&adresse='.rawurlencode(self::WIKI).'&retour=/admin/essai');
        self::assertSame(200, $recap->statut());
        $texte = html_entity_decode(strip_tags($recap->corps()), ENT_QUOTES);
        self::assertStringContainsString('Rien n\'est créé avant votre validation.', $texte);
        self::assertStringContainsString('Un wiki d\'essai, relié au portail.', $texte, 'description du profil');
        self::assertStringContainsString(self::RETOUR, $texte);
        self::assertStringContainsString('Non gérée par cette application', $texte, 'pas de déconnexion back-channel');
        self::assertStringContainsString('openid profile email groups', $texte);
        self::assertStringContainsString('Nom de chaque groupe', $texte);
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM applications_connectees')->fetchColumn(), 'rien de créé à l\'affichage');

        self::assertSame(404, $admin->get('/admin/applications/proposee?profil=inconnu.x')->statut());
        self::assertSame(404, $admin->get('/admin/applications/proposee?profil=autre.wiki')->statut(), 'profil mal déclaré ignoré');
        self::assertSame(404, $admin->get('/admin/applications/proposee')->statut());
        $invalide = $admin->post('/admin/applications/proposee', ['profil' => 'essai.wiki', 'adresse' => 'javascript:alert(1)', 'nom' => 'X', 'role' => 'contributeur', 'retour' => '//pirate.example'], pageDuFormulaire: '/admin/applications/proposee?profil=essai.wiki');
        self::assertSame(422, $invalide->statut());
        self::assertStringContainsString('href="/admin/applications"', $invalide->corps(), 'retour vers une autre origine refusé');
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM applications_connectees')->fetchColumn());

        $app = $this->creerDepuisProfil($admin);
        $ligne = $this->pdo->query('SELECT nom, adresses_retour, adresse_deconnexion, profil, module_origine, role_minimal FROM applications_connectees')->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['nom' => 'Wiki de l\'atelier', 'adresses_retour' => '["'.self::RETOUR.'"]', 'adresse_deconnexion' => null, 'profil' => 'essai.wiki', 'module_origine' => 'essai', 'role_minimal' => 'contributeur'], $ligne);
        // Bloc de configuration rempli par le noyau, montré une seule fois avec le secret.
        $config = html_entity_decode($app['page'], ENT_QUOTES);
        foreach (['OIDC_ISSUER=http://portail.test', 'OIDC_CLIENT_ID='.$app['client_id'], 'OIDC_CLIENT_SECRET='.$app['secret'], 'APP_URL='.self::WIKI, 'OIDC_ADDITIONAL_SCOPES=profile,email,groups'] as $ligneConfig) {
            self::assertStringContainsString($ligneConfig, $config);
        }
        self::assertStringContainsString('href="/admin/essai"', $app['page'], 'retour vers la page du module');
        $journal = $this->pdo->query("SELECT type_evenement, contexte FROM journal WHERE entite_type = 'core.application'")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('creation', $journal['type_evenement']);
        self::assertSame(['essai.wiki', 'essai'], [json_decode($journal['contexte'], true)['profil'], json_decode($journal['contexte'], true)['module_origine']]);
        self::assertStringNotContainsString($app['secret'], (string) $this->pdo->query('SELECT GROUP_CONCAT(COALESCE(contexte, \'\')) FROM journal')->fetchColumn());

        $fiche = $admin->get('/admin/applications/'.(int) $this->pdo->query('SELECT id FROM applications_connectees')->fetchColumn());
        self::assertStringContainsString('Créée par le module', html_entity_decode($fiche->corps(), ENT_QUOTES));
        // Renouveler le secret redonne la configuration, avec le nouveau secret.
        $id = (int) $this->pdo->query('SELECT id FROM applications_connectees')->fetchColumn();
        $nouveau = $admin->post('/admin/applications/'.$id.'/secret', ['confirmer' => '1'], pageDuFormulaire: '/admin/applications/'.$id)->corps();
        self::assertStringContainsString('OIDC_CLIENT_ID='.$app['client_id'], $nouveau);
        self::assertStringNotContainsString('OIDC_CLIENT_SECRET='.$app['secret'], $nouveau);
    }

    public function testGroupesAuFormatDuProfilEtModuleDesactive(): void
    {
        $admin = $this->admin();
        $app = $this->creerDepuisProfil($admin);
        self::assertSame(['LET — Lecteurs', 'LET — Contributeurs'], $this->groupesTransmis($app['client_id'], $app['secret'], self::RETOUR), 'liste de noms');

        // Application créée à la main : format d'avant (objets), inchangé.
        $page = $admin->post('/admin/applications', ['nom' => 'Nextcloud', 'adresses' => 'https://cloud.example.org/apps/user_oidc/code', 'role' => 'contributeur'], pageDuFormulaire: '/admin/applications/nouvelle');
        preg_match('#client ID\)</dt><dd><code>([a-f0-9]{32})</code>#', $page->corps(), $id);
        preg_match('#client secret\)</dt><dd><code>([A-Za-z0-9_-]{43})</code>#', $page->corps(), $secret);
        self::assertSame([['gid' => 'role-lecteur', 'displayName' => 'LET — Lecteurs'], ['gid' => 'role-contributeur', 'displayName' => 'LET — Contributeurs']],
            $this->groupesTransmis($id[1], $secret[1], 'https://cloud.example.org/apps/user_oidc/code'));

        // Module d'origine désactivé : la connexion continue, avec le profil par défaut, et la liste le signale.
        self::assertSame([['gid' => 'role-lecteur', 'displayName' => 'LET — Lecteurs'], ['gid' => 'role-contributeur', 'displayName' => 'LET — Contributeurs']],
            $this->groupesTransmis($app['client_id'], $app['secret'], self::RETOUR, []));
        $sansModule = $this->navigateur([], '192.0.2.41');
        $sansModule->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $sansModule->oublierJeton();
        self::assertStringContainsString('Profil indisponible', $sansModule->get('/admin/applications')->corps());
        self::assertStringNotContainsString('Profil indisponible', $admin->get('/admin/applications')->corps());
    }

    public function testReserveALAdministrateur(): void
    {
        foreach (['sophie', 'lea'] as $compte) {
            $nav = $this->navigateur(ip: '192.0.2.'.('sophie' === $compte ? '50' : '51'));
            $nav->connecter($compte, self::MOT_DE_PASSE);
            $nav->oublierJeton();
            self::assertSame(403, $nav->get('/admin/applications/proposee?profil=essai.wiki')->statut());
            self::assertSame(403, $nav->post('/admin/applications/proposee', ['profil' => 'essai.wiki', 'adresse' => self::WIKI, 'nom' => 'X', 'role' => 'lecteur'], pageDuFormulaire: '/')->statut());
        }
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM applications_connectees')->fetchColumn());
    }
}
