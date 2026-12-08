<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Wiki;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Http\ClientHttpEnregistre;
use Blobora\Modules\Wiki\Module as ModuleWiki;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Navigateur;

/**
 * WIK-02 — module Wiki 1.0.0 (modules/wiki/SPECIFICATION.md §3) : réglages et
 * secret chiffré, essai de connexion à l'API de BookStack, BookStack dans le
 * portail. Aucune requête ne part sur le réseau (ClientHttpEnregistre).
 */
final class WikiTest extends StockInstalle
{
    private const BOOKSTACK = 'https://wiki.lestransitionneurs.fr';

    private const JETON_ID = 'Ab12Cd34Ef56Gh78Ij90Kl12Mn34Op56';

    private const SECRET = 'Zz98Yy76Xx54Ww32Vv10Uu98Tt76Ss54';

    protected function modulesInstalles(): array
    {
        return [new ModuleWiki()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCompte('bernard', Role::Contributeur);
        $this->creerCompte('lea', Role::Lecteur);
    }

    protected function tearDown(): void
    {
        ClientHttpEnregistre::$simulateur = null;
        parent::tearDown();
    }

    private function admin(): Navigateur
    {
        $admin = $this->navigateur(ip: '192.0.2.40');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/wiki');

        return $admin;
    }

    private function contributeur(): Navigateur
    {
        $nav = $this->navigateur(ip: '192.0.2.110');
        $nav->connecter('bernard', self::MOT_DE_PASSE);

        return $nav;
    }

    private function configurer(Navigateur $admin, string $affichage = 'integre'): void
    {
        $reponse = $admin->post('/admin/wiki', ['adresse' => self::BOOKSTACK.'/', 'jeton_id' => self::JETON_ID, 'jeton_secret' => self::SECRET, 'affichage' => $affichage]);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
    }

    /** @return list<array<string, mixed>> */
    private function envois(): array
    {
        $fichier = $this->racine->chemin.'/var/http-sortant.jsonl';

        return is_file($fichier) ? array_map(static fn (string $l): array => json_decode($l, true), array_values(array_filter(explode("\n", (string) file_get_contents($fichier))))) : [];
    }

    public function testNonConfigureEtDroits(): void
    {
        $nav = $this->contributeur();
        self::assertStringContainsString('Le wiki n&#039;est pas encore relié à BookStack.', $nav->get('/')->corps(), 'tuile de l\'accueil');
        $page = $nav->get('/wiki');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('Un administrateur doit d&#039;abord le régler.', $page->corps());
        self::assertStringNotContainsString('href="/admin/wiki"', $page->corps(), 'pas de lien vers les réglages pour un contributeur');
        self::assertSame(403, $nav->get('/admin/wiki')->statut());
        self::assertSame(403, $nav->post('/admin/wiki', ['adresse' => 'https://pirate.example'], true, '/')->statut(), 'écriture refusée côté serveur');

        $lecteur = $this->navigateur(ip: '192.0.2.130');
        $lecteur->connecter('lea', self::MOT_DE_PASSE);
        self::assertSame(403, $lecteur->get('/wiki')->statut());
        self::assertStringNotContainsString('href="/wiki"', $lecteur->get('/')->corps());

        self::assertStringContainsString('href="/admin/wiki"', $this->admin()->get('/admin')->corps(), 'réglages dans Administration');
    }

    public function testReglagesEtSecretChiffre(): void
    {
        $admin = $this->admin();
        $erreur = $admin->post('/admin/wiki', ['adresse' => 'ftp://wiki.example', 'jeton_id' => 'pas un jeton', 'jeton_secret' => self::SECRET, 'affichage' => 'integre']);
        self::assertSame(422, $erreur->statut());
        self::assertStringContainsString('Adresse invalide', $erreur->corps());
        self::assertStringContainsString('ne contient que des lettres et des chiffres', $erreur->corps());
        self::assertStringNotContainsString(self::SECRET, $erreur->corps(), 'le secret saisi n\'est jamais renvoyé');
        self::assertSame(422, $admin->post('/admin/wiki', ['adresse' => self::BOOKSTACK, 'jeton_id' => self::JETON_ID, 'jeton_secret' => '', 'affichage' => 'integre'])->statut(), 'identifiant sans secret');

        $this->configurer($admin);
        $page = $admin->get('/admin/wiki');
        self::assertStringContainsString('value="'.self::BOOKSTACK.'"', $page->corps());
        self::assertStringContainsString('Un secret est enregistré.', $page->corps());
        self::assertStringNotContainsString(self::SECRET, $page->corps());
        self::assertSame('no-store', $page->entete('Cache-Control'));
        self::assertStringContainsString('ALLOWED_IFRAME_HOSTS=&quot;http://portail.test&quot;', $page->corps());

        $stocke = (string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'wiki.jeton_secret'")->fetchColumn();
        self::assertNotSame('', $stocke);
        self::assertStringNotContainsString(self::SECRET, $stocke, 'secret chiffré en base');
        $journal = implode("\n", array_map(static fn (array $l): string => implode(' ', array_map('strval', $l)), $this->pdo->query('SELECT entite_code, ancienne_valeur, nouvelle_valeur, contexte FROM journal')->fetchAll(\PDO::FETCH_NUM)));
        self::assertStringContainsString('wiki.jeton_secret', $journal, 'changement du secret journalisé');
        self::assertStringContainsString('wiki.adresse', $journal);
        self::assertStringNotContainsString(self::SECRET, $journal, 'jamais le secret dans le journal');

        // Secret laissé vide : on garde l'ancien ; « Retirer le jeton » l'efface.
        self::assertSame(303, $admin->post('/admin/wiki', ['adresse' => self::BOOKSTACK, 'jeton_id' => self::JETON_ID, 'jeton_secret' => '', 'affichage' => 'onglet'])->statut());
        self::assertSame($stocke, (string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'wiki.jeton_secret'")->fetchColumn());
        self::assertSame(303, $admin->post('/admin/wiki', ['adresse' => self::BOOKSTACK, 'jeton_id' => '', 'jeton_secret' => '', 'effacer_jeton' => '1', 'affichage' => 'onglet'])->statut());
        self::assertSame('""', (string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'wiki.jeton_secret'")->fetchColumn());
        self::assertStringContainsString('Aucun secret enregistré.', $admin->get('/admin/wiki')->corps());
    }

    public function testEssaiDeConnexion(): void
    {
        $admin = $this->admin();
        $sans = $admin->post('/admin/wiki/essai', [], true, '/admin/wiki');
        self::assertSame(303, $sans->statut(), 'rien de réglé : message, aucune requête');
        self::assertSame([], $this->envois());

        $this->configurer($admin);
        $reponses = [[200, '{"data":[],"total":0}'], [401, '{"error":{"code":401}}'], [403, '{"error":{"code":403}}'], [0, ''], [200, '<html>Apache</html>']];
        $attendus = ['Connexion réussie', 'BookStack refuse le jeton', 'Accéder à l&#039;API du système', 'BookStack est injoignable', 'pas comme BookStack'];
        foreach ($reponses as $i => [$statut, $corps]) {
            ClientHttpEnregistre::$simulateur = static fn (): array => [$statut, $corps];
            $page = $admin->post('/admin/wiki/essai', [], true, '/admin/wiki');
            self::assertSame(200, $page->statut());
            self::assertStringContainsString($attendus[$i], $page->corps());
        }

        $envois = $this->envois();
        self::assertCount(5, $envois);
        self::assertSame(self::BOOKSTACK.'/api/books', $envois[0]['url']);
        self::assertSame('GET', $envois[0]['methode']);
        self::assertSame(['count' => '1'], $envois[0]['champs']);
        self::assertSame('Token ***', $envois[0]['entetes']['Authorization'], 'secret masqué dans la trace');
        self::assertStringNotContainsString(self::SECRET, (string) file_get_contents($this->racine->chemin.'/var/http-sortant.jsonl'));
    }

    public function testBookStackDansLePortail(): void
    {
        $this->configurer($this->admin());
        $nav = $this->contributeur();
        self::assertStringContainsString('Ouvrir le wiki', self::texte($nav->get('/')->corps()), 'tuile de l\'accueil');

        $page = $nav->get('/wiki');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('<iframe class="cadre-integre__cadre" src="'.self::BOOKSTACK.'"', $page->corps());
        self::assertStringContainsString('Ouvrir le wiki dans un nouvel onglet', $page->corps(), 'lien de secours');
        $csp = (string) $page->entete('Content-Security-Policy');
        self::assertStringContainsString("frame-src 'self' ".self::BOOKSTACK.';', $csp, 'seule l\'origine de BookStack est admise dans le cadre');
        self::assertNull($page->entete('X-Portail-Cadre'), 'en-tête interne retiré');

        // Les autres pages n'admettent aucun cadre extérieur.
        self::assertStringContainsString("frame-src 'self';", (string) $nav->get('/')->entete('Content-Security-Policy'));

        // À la place de la page du portail.
        self::assertSame(303, $this->admin()->post('/admin/wiki', ['adresse' => self::BOOKSTACK, 'jeton_id' => self::JETON_ID, 'jeton_secret' => '', 'affichage' => 'onglet'])->statut());
        $redirection = $nav->get('/wiki');
        self::assertContains($redirection->statut(), [302, 303]);
        self::assertSame(self::BOOKSTACK, $redirection->entete('Location'));
    }
}
