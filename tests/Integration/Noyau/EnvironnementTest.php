<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Noyau;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Infrastructure\Courriel\TransportEnregistre;
use Blobora\Core\Install\FichierConfiguration;
use Blobora\Core\Kernel\Config;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Service\Courriels;
use Blobora\Core\Service\EvenementsDiffuses;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/**
 * Phase 58 — environnement du portail (docs/specifications/environnements.md, ADR 0043) :
 * bandeau et préfixes, garde des courriels et des envois, robots, déclaration à l'écran de mise à jour.
 */
final class EnvironnementTest extends PortailInstalle
{
    private const CONTROLE = 'controle@exemple.org';

    /** @param array<string, string> $env */
    private function nav(array $env, string $ip = '192.0.2.58'): Navigateur
    {
        return new Navigateur($this->racine->chemin, $this->modulesInstalles(), $ip, $env);
    }

    private function recette(bool $avecControle = true): Navigateur
    {
        return $this->nav(['PORTAIL_ENVIRONNEMENT' => 'recette'] + ($avecControle ? ['PORTAIL_ENVIRONNEMENT_COURRIEL_CONTROLE' => self::CONTROLE] : []));
    }

    private function kernel(Navigateur $nav): Kernel
    {
        $kernel = $nav->kernel();
        $kernel->demarrer();

        return $kernel;
    }

    private function activerCourriels(): void
    {
        $reglages = json_encode(['actif' => true, 'mode' => 'smtp', 'hote' => 'smtp.exemple.fr', 'port' => 25, 'securite' => 'tls', 'identifiant' => '', 'expediteur' => 'portail@exemple.fr', 'expediteur_nom' => 'Le portail'], JSON_THROW_ON_ERROR);
        $this->pdo->prepare("INSERT INTO parametres (cle, valeur) VALUES ('courriel.reglages', ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)")->execute([$reglages]);
    }

    /** Retire la clé « environnement » de var/config.php : portail installé avant cette fonction. */
    private function configurationSansEnvironnement(): string
    {
        $fichier = $this->racine->chemin.'/var/'.Config::FICHIER;
        $config = require $fichier;
        unset($config['environnement']);
        FichierConfiguration::ecrire($fichier, $config, 'le test');

        return $fichier;
    }

    public function testBandeauPrefixesEtRobotsHorsProduction(): void
    {
        $nav = $this->recette();
        $page = $nav->get('/connexion');

        self::assertSame(200, $page->statut());
        self::assertStringContainsString('bandeau-environnement--test', $page->corps());
        self::assertStringContainsString('Environnement : Recette.', $page->corps());
        self::assertStringContainsString('<title>[Recette] ', $page->corps());
        self::assertSame('noindex, nofollow', $page->entete('X-Robots-Tag'));
        self::assertSame("User-agent: *\nDisallow: /\n", $nav->get('/robots.txt')->corps());
        $manifeste = json_decode($nav->get('/manifest.webmanifest')->corps(), true);
        self::assertStringStartsWith('[Recette] ', $manifeste['name']);
        self::assertSame('Recette', $manifeste['short_name']);

        $preproduction = $this->nav(['PORTAIL_ENVIRONNEMENT' => 'preproduction'])->get('/connexion')->corps();
        self::assertStringContainsString('bandeau-environnement--preproduction', $preproduction);
        self::assertStringContainsString('bandeau-environnement--developpement', $this->nav(['PORTAIL_ENVIRONNEMENT' => 'developpement'])->get('/connexion')->corps());
    }

    public function testRienEnProduction(): void
    {
        $nav = $this->navigateur();
        $page = $nav->get('/connexion');

        self::assertStringNotContainsString('bandeau-environnement', $page->corps());
        self::assertStringNotContainsString('<title>[', $page->corps());
        self::assertNull($page->entete('X-Robots-Tag'));
        self::assertSame("User-agent: *\nDisallow:\n", $nav->get('/robots.txt')->corps());
    }

    public function testRelachementRappeleDansLeBandeau(): void
    {
        $fichier = $this->racine->chemin.'/var/'.Config::FICHIER;
        $config = require $fichier;
        $config['environnement'] = ['nom' => 'preproduction', 'effets' => ['courriel' => 'reel']];
        FichierConfiguration::ecrire($fichier, $config, 'le test');

        self::assertStringContainsString('Courriels : envois réels', $this->navigateur()->get('/connexion')->corps());
    }

    public function testCourrielRedirigeVersLAdresseDeControle(): void
    {
        $this->activerCourriels();
        $courriels = $this->kernel($this->recette())->conteneur()->get(Courriels::class);

        self::assertTrue($courriels->programmer('core.essai', new Courriel('marie@exemple.fr', 'Rappel de retour', 'Bonjour Marie')));
        self::assertSame(['envoyes' => 1, 'echecs' => 0, 'abandons' => 0, 'retenus' => 0], $courriels->envoyerEnAttente());

        $envois = TransportEnregistre::lire($this->racine->chemin.'/var/courriels-sortants.jsonl');
        self::assertCount(1, $envois);
        self::assertSame(self::CONTROLE, $envois[0]['a'], 'le vrai destinataire n\'est jamais contacté');
        self::assertSame('[Recette] Rappel de retour', $envois[0]['sujet']);
        self::assertStringStartsWith("Destinataire d'origine : marie@exemple.fr\n\nBonjour Marie", $envois[0]['texte']);
    }

    public function testSansAdresseDeControleLeCourrielEstRetenu(): void
    {
        $this->activerCourriels();
        $courriels = $this->kernel($this->recette(false))->conteneur()->get(Courriels::class);

        $courriels->programmer('core.essai', new Courriel('marie@exemple.fr', 'Rappel', 'Bonjour'));
        self::assertSame(['envoyes' => 0, 'echecs' => 0, 'abandons' => 0, 'retenus' => 1], $courriels->envoyerEnAttente());
        self::assertSame([], TransportEnregistre::lire($this->racine->chemin.'/var/courriels-sortants.jsonl'));
        self::assertSame('retenu', $this->pdo->query('SELECT statut FROM courriels_sortants')->fetchColumn());
    }

    public function testEnvoisVersDAutresApplicationsRetenusPuisAbandonnes(): void
    {
        // Ligne en attente, par exemple venue d'une base de production restaurée.
        $this->pdo->exec("INSERT INTO evenements_sortants (evenement, destination, cible, donnees, statut, prochain_essai, cree_le) VALUES ('stock.objet.confie', 'messagerie.talk', 'abc', '{}', 'attente', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
        $nav = $this->recette();
        $bilan = $this->kernel($nav)->conteneur()->get(EvenementsDiffuses::class)->envoyerEnAttente();

        self::assertSame(1, $bilan['retenus']);
        self::assertSame(0, $bilan['envoyes']);
        self::assertFileDoesNotExist($this->racine->chemin.'/var/http-sortant.jsonl', 'aucune requête vers Talk ni Paheko');
        self::assertSame('retenu', $this->pdo->query('SELECT statut FROM evenements_sortants')->fetchColumn());

        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $page = $nav->get('/admin/maintenance');
        self::assertStringContainsString('id="environnement"', $page->corps());
        self::assertStringContainsString('stock.objet.confie → messagerie.talk', $page->corps());
        self::assertStringContainsString('Courriels redirigés vers controle@exemple.org', $page->corps());

        self::assertSame(303, $nav->post('/admin/maintenance/envois-retenus/abandonner', [], true, '/admin/maintenance')->statut());
        self::assertSame('abandonne', $this->pdo->query('SELECT statut FROM evenements_sortants')->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE type_evenement = 'envois_retenus_abandonnes'")->fetchColumn());
    }

    public function testPortailNonDeclareDeclareUneFoisALEcranDeMiseAJour(): void
    {
        $fichier = $this->configurationSansEnvironnement();
        $avant = require $fichier;
        $env = ['PORTAIL_APP_ENV' => 'prod', 'PORTAIL_MISES_A_JOUR_VERIFIER' => '0'];
        $nav = $this->nav($env);

        $page = $nav->get('/mise-a-jour');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('Nouveau : l&#039;environnement de ce portail', $page->corps());
        self::assertStringNotContainsString(' checked', $page->corps(), 'aucun environnement présélectionné');

        // Identification refusée : rien n'est écrit.
        self::assertSame(422, $nav->post('/mise-a-jour/environnement', ['environnement' => 'recette', 'identifiant' => self::ADMIN, 'mot_de_passe' => 'faux'], true, '/mise-a-jour')->statut());
        self::assertFalse(FichierConfiguration::environnementEcrit($this->racine->chemin.'/var'));

        $reponse = $nav->post('/mise-a-jour/environnement', [
            'environnement' => 'recette', 'courriel_controle' => self::CONTROLE, 'identifiant' => self::ADMIN, 'mot_de_passe' => self::MOT_DE_PASSE,
        ], true, '/mise-a-jour');
        self::assertSame(303, $reponse->statut(), $reponse->corps());
        self::assertSame('/mise-a-jour?environnement=declare', $reponse->entete('Location'));

        $apres = require $fichier;
        self::assertSame(['nom' => 'recette', 'courriel_controle' => self::CONTROLE], $apres['environnement']);
        unset($apres['environnement']);
        self::assertSame($avant, $apres, 'toutes les autres valeurs sont conservées');
        self::assertFileExists($this->racine->chemin.'/var/'.FichierConfiguration::COPIE_AVANT_ENVIRONNEMENT);
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE type_evenement = 'environnement_declare' AND entite_code = 'recette'")->fetchColumn());

        $suite = $this->nav($env)->get('/mise-a-jour?environnement=declare');
        self::assertStringContainsString('Environnement enregistré : Recette.', $suite->corps());
        self::assertStringNotContainsString('Nouveau : l&#039;environnement', $suite->corps(), 'la question n\'est posée qu\'une fois');
        $refus = $this->nav($env)->post('/mise-a-jour/environnement', ['environnement' => 'production'], true, '/connexion');
        self::assertSame(303, $refus->statut(), 'plus de déclaration une fois la clé écrite');
        self::assertSame('recette', (require $fichier)['environnement']['nom']);
    }

    public function testRepliQuandLaConfigurationNEstPasModifiable(): void
    {
        $fichier = $this->configurationSansEnvironnement();
        chmod($fichier, 0o440);
        if (is_writable($fichier)) {
            chmod($fichier, 0o640);
            self::markTestSkipped('Droits de fichier ignorés (exécution en super-utilisateur).');
        }
        $nav = $this->nav(['PORTAIL_APP_ENV' => 'prod', 'PORTAIL_MISES_A_JOUR_VERIFIER' => '0']);
        $nav->get('/mise-a-jour');
        $page = $nav->post('/mise-a-jour/environnement', ['environnement' => 'recette', 'identifiant' => self::ADMIN, 'mot_de_passe' => self::MOT_DE_PASSE], true, '/mise-a-jour');
        chmod($fichier, 0o640);

        self::assertSame(200, $page->statut());
        self::assertStringContainsString('considéré comme la production', $page->corps());
        self::assertStringContainsString('&#039;environnement&#039; =&gt; [&#039;nom&#039; =&gt; &#039;recette&#039;],', $page->corps());
        self::assertStringContainsString('/mise-a-jour?environnement=plus-tard', $page->corps());
    }

    public function testAFaireEtAvertissementTantQueNonDeclare(): void
    {
        $this->configurationSansEnvironnement();
        $nav = $this->nav(['PORTAIL_APP_ENV' => 'prod', 'PORTAIL_MISES_A_JOUR_VERIFIER' => '0']);
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);

        self::assertStringContainsString('Indiquez si ce portail est la production ou une copie d&#039;essai.', $nav->get('/')->corps());
        $maintenance = $nav->get('/admin/maintenance')->corps();
        self::assertStringContainsString('L&#039;environnement n&#039;est pas déclaré', $maintenance);
        self::assertStringContainsString('(non déclaré : considéré comme la production)', $nav->get('/admin/parametres')->corps());
    }

    public function testConfigurationInvalideEmpecheLeDemarrage(): void
    {
        $page = $this->nav(['PORTAIL_ENVIRONNEMENT' => 'développement'])->get('/connexion');

        self::assertSame(500, $page->statut());
        self::assertStringContainsString('Environnement inconnu', implode('', $this->racine->logs()), 'la raison est écrite dans le journal technique');
    }
}
