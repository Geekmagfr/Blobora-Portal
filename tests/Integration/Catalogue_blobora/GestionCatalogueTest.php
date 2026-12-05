<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Catalogue_blobora;

use Blobora\Core\Infrastructure\Catalogue\PublicationArchives;
use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Http\ClientHttpEnregistre;
use Blobora\Core\Install\FichierConfiguration;
use Blobora\Core\Kernel\Config;
use Blobora\Core\Kernel\Kernel;
use Blobora\Modules\Catalogue_blobora\Infrastructure\TransportSftpEnregistre;
use Blobora\Modules\Catalogue_blobora\Module;
use Blobora\Modules\Catalogue_blobora\Service\PublicationCatalogue;
use Blobora\Modules\Catalogue_blobora\Taches\RenouvellementCatalogue;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;
use Blobora\Tests\Unit\Catalogue_blobora\CatalogueBloboraTest;

/**
 * Phase 65 — module Gestion du catalogue (docs/specifications/catalogue-blobora.md §4, ADR 0047) :
 * Paramètres et coffre, renouvellement manuel et automatique, publication d'une version, reprise,
 * dépôt manuel. GitHub et le serveur du catalogue sont simulés ; rien ne part sur le réseau.
 */
final class GestionCatalogueTest extends PortailInstalle
{
    private const PHRASE = 'phrase secrète de la clé du projet de test';
    private const JETON = 'github_pat_secret_de_test_123';
    private const MAITRE = 'https://catalogue.test/catalogue.json';
    private const SECOURS = 'https://github.test/Geekmagfr/Blobora-Portal/releases/latest/download/catalogue.json';
    private const CLE_HOTE = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl';

    /** @var array{cle_publique: string, fichier: string} */
    private array $cle;

    /**
     * Fichiers des versions GitHub simulées : étiquette => nom => contenu.
     *
     * @var array<string, array<string, string>>
     */
    private array $versions = [];

    protected function modulesInstalles(): array
    {
        return [new Module()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->cle = SignatureCatalogue::generer(self::PHRASE);
        $this->configurer(['mises_a_jour' => ['catalogue' => [self::MAITRE, self::SECOURS], 'cle_publique' => $this->cle['cle_publique']]]);
        ClientHttpEnregistre::$simulateur = $this->serveur(...);
        ClientHttpEnregistre::$fichiers = [];
        TransportSftpEnregistre::$echec = null;
    }

    protected function tearDown(): void
    {
        ClientHttpEnregistre::$simulateur = null;
        ClientHttpEnregistre::$fichiers = [];
        TransportSftpEnregistre::$echec = null;
        parent::tearDown();
    }

    /** @param array<string, mixed> $ajout */
    private function configurer(array $ajout): void
    {
        $fichier = $this->racine->chemin.'/var/'.Config::FICHIER;
        $config = require $fichier;
        FichierConfiguration::ecrire($fichier, array_replace_recursive($config, $ajout), 'le test');
    }

    /** @param array<string, string> $env */
    private function admin(array $env = []): Navigateur
    {
        $admin = new Navigateur($this->racine->chemin, $this->modulesInstalles(), '192.0.2.65', $env + ['PORTAIL_ENVIRONNEMENT' => 'recette']);
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);

        return $admin;
    }

    private function kernel(): Kernel
    {
        $kernel = (new Navigateur($this->racine->chemin, $this->modulesInstalles(), '192.0.2.65', ['PORTAIL_ENVIRONNEMENT' => 'recette']))->kernel();
        $kernel->demarrer();

        return $kernel;
    }

    private function sftp(): string
    {
        return $this->racine->chemin.'/var/sftp-simule';
    }

    /** Catalogue signé publié aux deux adresses, expirant dans `$jours` jours. */
    private function publierEnLigne(int $jours, int $sequence = 202612010000): string
    {
        $contenu = json_encode(['format' => 1, 'sequence' => $sequence, 'publie_le' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400),
            'expire_le' => gmdate('Y-m-d\TH:i:s\Z', time() + $jours * 86400), 'composants' => ['core' => ['version' => '1.26.0']]], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n";
        @mkdir($this->sftp(), 0o777, true);
        file_put_contents($this->sftp().'/catalogue.json', $contenu);
        file_put_contents($this->sftp().'/catalogue.json.sig', SignatureCatalogue::signer($contenu, $this->cle['fichier'], self::PHRASE)."\n");
        $this->versions['v1.26.0'] = ['catalogue.json' => $contenu, 'catalogue.json.sig' => (string) file_get_contents($this->sftp().'/catalogue.json.sig')];

        return $contenu;
    }

    /**
     * GitHub et serveur du catalogue simulés.
     *
     * @param array<string, string> $champs
     * @param array<string, string> $entetes
     *
     * @return array{0: int, 1: string}
     */
    private function serveur(string $methode, string $url, array $champs, array $entetes): array
    {
        if (str_starts_with($url, self::MAITRE)) {
            $fichier = $this->sftp().'/'.basename($url);

            return is_file($fichier) ? [200, (string) file_get_contents($fichier)] : [404, ''];
        }
        $derniere = array_key_last($this->versions);
        if (str_starts_with($url, self::SECOURS)) {
            $nom = basename($url);

            return null !== $derniere && isset($this->versions[$derniere][$nom]) ? [200, $this->versions[$derniere][$nom]] : [404, ''];
        }
        if (1 === preg_match('#^https://api\.github\.com/repos/Geekmagfr/Blobora-Portal/releases/(?:tags/([^/]+)|latest)$#', $url, $m)) {
            $etiquette = ($m[1] ?? '') !== '' ? rawurldecode($m[1]) : $derniere;
            if (null === $etiquette || !isset($this->versions[$etiquette])) {
                return [404, '{}'];
            }
            $assets = [];
            foreach ($this->versions[$etiquette] as $nom => $contenu) {
                $chemin = $this->racine->chemin.'/var/github-'.$etiquette.'-'.$nom;
                file_put_contents($chemin, $contenu);
                $adresse = 'https://github.test/dl/'.$etiquette.'/'.$nom;
                ClientHttpEnregistre::$fichiers[$adresse] = $chemin;
                $assets[] = ['id' => crc32($etiquette.$nom), 'name' => $nom, 'browser_download_url' => $adresse, 'size' => \strlen($contenu)];
            }

            return [200, (string) json_encode(['id' => crc32($etiquette), 'tag_name' => $etiquette, 'assets' => $assets])];
        }
        if ('DELETE' === $methode && str_contains($url, '/releases/assets/')) {
            return [204, ''];
        }
        if ('POST' === $methode && 1 === preg_match('#^https://uploads\.github\.com/repos/Geekmagfr/Blobora-Portal/releases/(\d+)/assets\?name=(.+)$#', $url, $m)) {
            if ('Bearer '.self::JETON !== ($entetes['Authorization'] ?? '')) {
                return [401, '{}'];
            }
            foreach (array_keys($this->versions) as $etiquette) {
                if (crc32($etiquette) === (int) $m[1]) {
                    $this->versions[$etiquette][rawurldecode($m[2])] = (string) file_get_contents($champs['fichier']);
                }
            }

            return [201, '{}'];
        }

        return [404, ''];
    }

    private function importerCleEtReglages(Navigateur $admin): void
    {
        $admin->get('/admin/catalogue/reglages');
        $reponse = $admin->post('/admin/catalogue/reglages', ['hote' => 'blobora.geekmag.fr', 'port' => '22', 'utilisateur' => 'catalogue',
            'dossier' => '/var/www/blobora-catalogue', 'cle_hote' => 'blobora.geekmag.fr '.self::CLE_HOTE, 'depot' => 'Geekmagfr/Blobora-Portal',
            'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/catalogue/reglages');
        self::assertSame(303, $reponse->statut());
        $reponse = $admin->post('/admin/catalogue/reglages/secrets', ['cle_projet_fichier' => $this->cle['fichier'], 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/catalogue/reglages');
        self::assertSame(303, $reponse->statut());
    }

    /** @return array<string, mixed> */
    private function derniereOperation(): array
    {
        $ligne = $this->pdo->query('SELECT * FROM catalogue_blobora_operations ORDER BY id DESC LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        self::assertIsArray($ligne);

        return $ligne;
    }

    private function journal(string $type): int
    {
        $requete = $this->pdo->prepare('SELECT COUNT(*) FROM journal WHERE type_evenement = ?');
        $requete->execute([$type]);

        return (int) $requete->fetchColumn();
    }

    private function aucunSecretEcrit(): void
    {
        $journal = (string) json_encode($this->pdo->query('SELECT * FROM journal')->fetchAll(\PDO::FETCH_ASSOC));
        $parametres = (string) json_encode($this->pdo->query('SELECT * FROM parametres')->fetchAll(\PDO::FETCH_ASSOC));
        $operations = (string) json_encode($this->pdo->query('SELECT * FROM catalogue_blobora_operations')->fetchAll(\PDO::FETCH_ASSOC));
        $traces = (string) @file_get_contents($this->racine->chemin.'/var/http-sortant.jsonl').(string) @file_get_contents($this->racine->chemin.'/var/sftp-sortant.jsonl');
        foreach (glob($this->racine->chemin.'/var/logs/*') ?: [] as $fichier) {
            $traces .= (string) file_get_contents($fichier);
        }
        foreach ([self::PHRASE, self::JETON, 'OPENSSH PRIVATE KEY'] as $secret) {
            foreach (['journal' => $journal, 'parametres' => $parametres, 'opérations' => $operations, 'traces' => $traces] as $ou => $texte) {
                self::assertStringNotContainsString($secret, $texte, 'secret dans : '.$ou);
            }
        }
    }

    public function testIndisponibleEnProduction(): void
    {
        $production = new Navigateur($this->racine->chemin, $this->modulesInstalles(), '192.0.2.65', ['PORTAIL_ENVIRONNEMENT' => 'production']);
        $production->connecter(self::ADMIN, self::MOT_DE_PASSE);
        self::assertSame(404, $production->get('/admin/catalogue')->statut());
        self::assertSame(200, $this->admin()->get('/admin/catalogue')->statut());
    }

    public function testAProposCreditLesLogicielsLibres(): void
    {
        $page = $this->admin()->get('/a-propos')->corps();
        self::assertStringContainsString('Logiciels libres utilisés', $page);
        self::assertStringContainsString('twig/twig', $page, 'bibliothèque Composer, lue automatiquement');
        self::assertStringContainsString('league/commonmark', $page);
        self::assertStringNotContainsString('phpunit/phpunit', $page, 'pas les outils de développement');
        self::assertStringContainsString('jsQR', $page, 'composant déclaré par le noyau');
        self::assertStringContainsString('OpenSSH', $page, 'composant déclaré par un module actif');
        self::assertStringContainsString('Apache-2.0', $page);

        $production = new Navigateur($this->racine->chemin, $this->modulesInstalles(), '192.0.2.65', ['PORTAIL_ENVIRONNEMENT' => 'production']);
        $production->connecter(self::ADMIN, self::MOT_DE_PASSE);
        self::assertStringNotContainsString('OpenSSH', $production->get('/a-propos')->corps(), 'module non chargé : pas crédité');
    }

    public function testParametresEtCoffre(): void
    {
        $admin = $this->admin();
        $tableau = $admin->get('/admin/catalogue')->corps();
        self::assertStringContainsString('Choisissez comment ce portail garde vos clés', $tableau);

        $admin->get('/admin/catalogue/reglages');
        self::assertSame(422, $admin->post('/admin/catalogue/reglages/secrets', ['cle_projet_fichier' => $this->cle['fichier'], 'mot_de_passe' => 'faux'], true, '/admin/catalogue/reglages')->statut());
        $autre = SignatureCatalogue::generer(self::PHRASE);
        $refus = $admin->post('/admin/catalogue/reglages/secrets', ['cle_projet_fichier' => $autre['fichier'], 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/catalogue/reglages');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('pas celle que livre le portail', $refus->corps());
        $refus = $admin->post('/admin/catalogue/reglages/secrets', ['cle_projet_fichier' => $this->cle['fichier'], 'phrase_projet' => 'mauvaise phrase', 'phrase_projet_memoriser' => '1', 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/catalogue/reglages');
        self::assertSame(422, $refus->statut(), 'une phrase fausse n\'est pas mémorisée');

        $this->importerCleEtReglages($admin);
        self::assertStringNotContainsString('Choisissez comment ce portail garde vos clés', $admin->get('/admin/catalogue')->corps(), 'choix fait');
        $reglages = $admin->get('/admin/catalogue/reglages')->corps();
        self::assertStringContainsString(SignatureCatalogue::empreinte($this->cle['cle_publique']), $reglages);
        self::assertStringContainsString('SHA256:', $reglages, 'empreinte de la clé du serveur');
        self::assertFileExists($this->racine->chemin.'/var/cles/catalogue_blobora/cle_projet.json');
        self::assertFileDoesNotExist($this->racine->chemin.'/var/cles/catalogue_blobora/cle_projet.secret', 'rien de mémorisé par défaut');

        $admin->post('/admin/catalogue/reglages/secrets', ['phrase_projet' => self::PHRASE, 'phrase_projet_memoriser' => '1', 'jeton_github' => self::JETON,
            'jeton_github_memoriser' => '1', 'sftp_cle' => CatalogueBloboraTest::cleSsh(false), 'sftp_cle_memoriser' => '1', 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/catalogue/reglages');
        self::assertFileExists($this->racine->chemin.'/var/cles/catalogue_blobora/cle_projet.secret');
        self::assertFileExists($this->racine->chemin.'/var/cles/catalogue_blobora/sftp.cle');
        self::assertSame(2, $this->journal('secret_memorise'));
        self::assertGreaterThanOrEqual(2, $this->journal('cle_importee'));

        $telechargement = $admin->post('/admin/catalogue/cles/cle_projet/telecharger', ['mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/catalogue/reglages');
        self::assertSame(200, $telechargement->statut());
        self::assertSame(trim($this->cle['fichier']), $telechargement->corps());

        $admin->post('/admin/catalogue/reglages/oublier/github', ['cle' => '1', 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/catalogue/reglages');
        self::assertFileDoesNotExist($this->racine->chemin.'/var/cles/catalogue_blobora/github.secret');
        $this->aucunSecretEcrit();
    }

    public function testGenererLaCleSshTelechargerUneFoisEtTesterLaConnexion(): void
    {
        $admin = $this->admin();
        $this->importerCleEtReglages($admin);
        $page = $admin->get('/admin/catalogue/reglages')->corps();
        self::assertStringContainsString('Générer une clé SSH dédiée', $page);
        self::assertStringContainsString('KeePass', $page, 'conseil de sauvegarde des clés de signature');

        self::assertSame(422, $admin->post('/admin/catalogue/reglages/ssh/generer', ['mot_de_passe' => 'faux'], true, '/admin/catalogue/reglages')->statut());
        self::assertSame(303, $admin->post('/admin/catalogue/reglages/ssh/generer', ['mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/catalogue/reglages')->statut());
        $page = $admin->get('/admin/catalogue/reglages')->corps();
        self::assertSame(1, preg_match('#restrict (ssh-ed25519 AAAA[A-Za-z0-9+/=]+) blobora-catalogue#', $page, $ligne), 'ligne authorized_keys affichée');
        self::assertStringContainsString('ne sera proposée qu&#039;une fois', $page);
        self::assertStringContainsString('KeePass', $page);
        self::assertStringNotContainsString('PRIVATE KEY', $page, 'la clé privée n\'est jamais affichée');
        self::assertSame(1, $this->journal('cle_ssh_generee'));

        $cle = $admin->post('/admin/catalogue/reglages/ssh/telecharger', ['mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/catalogue/reglages');
        self::assertSame(200, $cle->statut());
        self::assertStringStartsWith('-----BEGIN OPENSSH PRIVATE KEY-----', $cle->corps());
        self::assertSame($ligne[1], \Blobora\Modules\Catalogue_blobora\Domain\CleSsh::clePublique($cle->corps()));
        self::assertSame(303, $admin->post('/admin/catalogue/reglages/ssh/telecharger', ['mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/catalogue/reglages')->statut(), 'une seule fois');
        self::assertStringNotContainsString('Télécharger la clé privée', $admin->get('/admin/catalogue/reglages')->corps());

        $this->publierEnLigne(20);
        self::assertSame(303, $admin->post('/admin/catalogue/reglages/ssh/tester', [], true, '/admin/catalogue/reglages')->statut());
        self::assertStringContainsString('Connexion réussie : le dossier du catalogue contient 2 fichier(s), dont catalogue.json.', $admin->get('/admin/catalogue/reglages')->corps());
        self::assertStringContainsString('"test":true', (string) file_get_contents($this->racine->chemin.'/var/sftp-sortant.jsonl'));
        TransportSftpEnregistre::$echec = 'catalogue_blobora.erreurs.sftp_hote';
        $admin->post('/admin/catalogue/reglages/ssh/tester', [], true, '/admin/catalogue/reglages');
        self::assertStringContainsString('La clé du serveur ne correspond pas', $admin->get('/admin/catalogue/reglages')->corps());

        // La clé générée sert à publier, sans rien saisir pour le SFTP.
        self::assertNotContains('cle_ssh', $this->kernel()->conteneur()->get(PublicationCatalogue::class)->aSaisir());
        $this->aucunSecretEcrit();
    }

    public function testRenouvellementManuelPuisRepriseApresUnEchec(): void
    {
        $this->publierEnLigne(5);
        $admin = $this->admin();
        $this->importerCleEtReglages($admin);
        $admin->post('/admin/catalogue/actualiser', [], true, '/admin/catalogue');
        $tableau = $admin->get('/admin/catalogue')->corps();
        self::assertMatchesRegularExpression('/à renouveler \([45] jours\)/', $tableau, 'jours entiers restants : 4 ou 5 selon la seconde');
        $accueil = $admin->get('/')->corps();
        self::assertStringContainsString('Le catalogue des versions expire le', $accueil, '« À faire » de l\'accueil');

        // Le dépôt SFTP échoue : l'opération s'arrête à cette étape, GitHub a déjà reçu le catalogue.
        TransportSftpEnregistre::$echec = 'catalogue_blobora.erreurs.sftp';
        $secrets = ['phrase_projet' => self::PHRASE, 'jeton_github' => self::JETON, 'cle_ssh' => CatalogueBloboraTest::cleSsh(false)];
        $admin->get('/admin/catalogue');
        $echec = $admin->post('/admin/catalogue/renouveler', $secrets, true, '/admin/catalogue');
        self::assertSame(303, $echec->statut());
        $operation = $this->derniereOperation();
        self::assertSame('echouee', $operation['statut']);
        self::assertSame('sftp', $operation['etape']);
        self::assertSame(1, $this->journal('renouvellement_echoue'));
        $page = $admin->get('/admin/catalogue/operations/'.$operation['uuid'])->corps();
        self::assertStringContainsString('Déposer sur le serveur du catalogue', $page);
        self::assertStringContainsString('/poursuivre', $page, 'Reprendre');

        $reprise = $admin->post('/admin/catalogue/operations/'.$operation['uuid'].'/poursuivre', $secrets, true, '/admin/catalogue/operations/'.$operation['uuid']);
        self::assertSame(303, $reprise->statut());
        $operation = $this->derniereOperation();
        self::assertSame('terminee', $operation['statut']);
        self::assertGreaterThan(202612010000, (int) $operation['sequence']);
        $publie = json_decode((string) file_get_contents($this->sftp().'/catalogue.json'), true);
        self::assertIsArray($publie);
        self::assertSame((int) $operation['sequence'], $publie['sequence']);
        self::assertGreaterThan(time() + 25 * 86400, strtotime($publie['expire_le']), 'repoussé de 30 jours');
        self::assertTrue(SignatureCatalogue::verifier((string) file_get_contents($this->sftp().'/catalogue.json'), trim((string) file_get_contents($this->sftp().'/catalogue.json.sig')), $this->cle['cle_publique']));
        self::assertSame($this->versions['v1.26.0']['catalogue.json'], file_get_contents($this->sftp().'/catalogue.json'), 'les deux adresses publient le même catalogue');
        self::assertSame(1, $this->journal('catalogue_renouvele'));
        self::assertStringNotContainsString('Le catalogue des versions expire le', $admin->get('/')->corps(), 'plus d\'« À faire » une fois renouvelé');
        $this->aucunSecretEcrit();
    }

    public function testRenouvellementAutomatiqueParLaTache(): void
    {
        $this->publierEnLigne(20);
        $admin = $this->admin();
        $this->importerCleEtReglages($admin);
        $tache = $this->kernel()->conteneur()->get(RenouvellementCatalogue::class);
        self::assertInstanceOf(RenouvellementCatalogue::class, $tache);
        self::assertStringContainsString('rien à renouveler', $tache->executer()->texte);

        $this->publierEnLigne(5);
        $rapport = $this->kernel()->conteneur()->get(RenouvellementCatalogue::class)->executer();
        self::assertTrue($rapport->aRegarder, 'rien de mémorisé : à faire à la main');
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM catalogue_blobora_operations')->fetchColumn());

        $admin->post('/admin/catalogue/reglages/secrets', ['phrase_projet' => self::PHRASE, 'phrase_projet_memoriser' => '1', 'jeton_github' => self::JETON,
            'jeton_github_memoriser' => '1', 'sftp_cle' => CatalogueBloboraTest::cleSsh(false), 'sftp_cle_memoriser' => '1', 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/catalogue/reglages');
        $rapport = $this->kernel()->conteneur()->get(RenouvellementCatalogue::class)->executer();
        self::assertFalse($rapport->aRegarder, $rapport->texte);
        $operation = $this->derniereOperation();
        self::assertSame('terminee', $operation['statut']);
        self::assertNull($operation['lancee_par'], 'lancée par la tâche');
        self::assertStringContainsString('"automatique":true', (string) $this->pdo->query("SELECT contexte FROM journal WHERE type_evenement = 'catalogue_renouvele'")->fetchColumn());
        $this->aucunSecretEcrit();
    }

    public function testPublicationDUneVersion(): void
    {
        $this->publierEnLigne(20);
        // Version construite par la CI : archive du portail et catalogue non signé.
        $travail = $this->racine->chemin.'/var/construction';
        mkdir($travail.'/blobora-1.27.0/src/Core', 0o777, true);
        file_put_contents($travail.'/blobora-1.27.0/src/Core/noyau.json', (string) json_encode(['id' => 'core', 'version' => '1.27.0']));
        PublicationArchives::compresser($travail.'/blobora-1.27.0', $travail.'/blobora-1.27.0.zip');
        $this->versions['v1.27.0'] = [
            'blobora-1.27.0.zip' => (string) file_get_contents($travail.'/blobora-1.27.0.zip'),
            'catalogue.json' => (string) json_encode(['format' => 1, 'sequence' => 1, 'publie_le' => '2026-12-05T00:00:00Z', 'expire_le' => '2027-01-04T00:00:00Z',
                'composants' => ['core' => ['version' => '1.27.0', 'archive' => 'https://github.com/Geekmagfr/Blobora-Portal/releases/download/v1.27.0/blobora-1.27.0.zip']]]),
        ];
        $admin = $this->admin();
        $this->importerCleEtReglages($admin);

        $admin->get('/admin/catalogue/publier');
        self::assertSame(303, $admin->post('/admin/catalogue/publier', ['etiquette' => 'pas une étiquette'], true, '/admin/catalogue/publier')->statut());
        $preparation = $admin->post('/admin/catalogue/publier', ['etiquette' => 'v1.27.0'], true, '/admin/catalogue/publier');
        self::assertSame(303, $preparation->statut());
        $operation = $this->derniereOperation();
        self::assertSame('en_cours', $operation['statut']);
        self::assertSame('signer', $operation['etape'], 'en attente de confirmation : rien n\'est signé');
        $page = $admin->get('/admin/catalogue/operations/'.$operation['uuid'])->corps();
        self::assertStringContainsString('Confirmer la publication', $page);
        self::assertStringContainsString('<code>core</code> 1.27.0', $page);

        $secrets = ['phrase_projet' => self::PHRASE, 'jeton_github' => self::JETON, 'cle_ssh' => CatalogueBloboraTest::cleSsh(false)];
        $sansMotDePasse = $admin->post('/admin/catalogue/operations/'.$operation['uuid'].'/poursuivre', $secrets, true, '/admin/catalogue/operations/'.$operation['uuid']);
        self::assertSame(422, $sansMotDePasse->statut(), 'publier demande le mot de passe');
        $admin->post('/admin/catalogue/operations/'.$operation['uuid'].'/poursuivre', $secrets + ['mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/catalogue/operations/'.$operation['uuid']);
        $operation = $this->derniereOperation();
        self::assertSame('terminee', $operation['statut'], (string) $operation['erreur']);

        // L'archive déposée sur GitHub porte maintenant sa signature, et le catalogue publié son empreinte.
        $publie = json_decode($this->versions['v1.27.0']['catalogue.json'], true);
        self::assertIsArray($publie);
        self::assertSame(hash('sha256', $this->versions['v1.27.0']['blobora-1.27.0.zip']), $publie['composants']['core']['sha256']);
        self::assertSame($this->versions['v1.27.0']['catalogue.json'], file_get_contents($this->sftp().'/catalogue.json'));
        $traces = (string) file_get_contents($this->racine->chemin.'/var/http-sortant.jsonl');
        self::assertStringContainsString('uploads.github.com/repos/Geekmagfr/Blobora-Portal/releases/'.crc32('v1.27.0').'/assets?name=blobora-1.27.0.zip', $traces);
        self::assertSame(1, $this->journal('catalogue_publie'));
        $this->aucunSecretEcrit();
    }

    public function testDepotManuelQuandLaPublicationNEstPasReelle(): void
    {
        $this->publierEnLigne(5);
        $this->configurer(['environnement' => ['effets' => ['publication_catalogue' => 'bloque']]]);
        $admin = $this->admin();
        $this->importerCleEtReglages($admin);
        self::assertStringContainsString('la publication du catalogue n&#039;est pas réelle', $admin->get('/admin/catalogue')->corps());
        $admin->post('/admin/catalogue/renouveler', ['phrase_projet' => self::PHRASE], true, '/admin/catalogue');
        $operation = $this->derniereOperation();
        self::assertSame('terminee', $operation['statut'], (string) $operation['erreur']);
        self::assertStringNotContainsString('uploads.github.com', (string) @file_get_contents($this->racine->chemin.'/var/http-sortant.jsonl'), 'rien de déposé');
        self::assertFileDoesNotExist($this->racine->chemin.'/var/sftp-sortant.jsonl');
        $page = $admin->get('/admin/catalogue/operations/'.$operation['uuid'])->corps();
        self::assertStringContainsString('Fichiers à déposer vous-même', $page);
        $fichier = $admin->get('/admin/catalogue/operations/'.$operation['uuid'].'/fichiers/catalogue.json.sig');
        self::assertSame(200, $fichier->statut());
        self::assertSame(404, $admin->get('/admin/catalogue/operations/'.$operation['uuid'].'/fichiers/..%2Fconfig.php')->statut());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM catalogue_blobora_operations WHERE type = 'renouvellement'")->fetchColumn());
        self::assertSame(PublicationCatalogue::ETAPES['renouvellement'], ['lire', 'signer', 'github', 'sftp', 'verifier']);
    }
}
