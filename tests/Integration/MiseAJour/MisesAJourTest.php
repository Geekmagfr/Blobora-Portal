<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\MiseAJour;

use Blobora\Core\Domain\Catalogue\CatalogueVersions;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Catalogue\PublicationArchives;
use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Catalogue\SignatureModule;
use Blobora\Core\Infrastructure\Http\ClientHttpEnregistre;
use Blobora\Core\Infrastructure\MiseAJour\SauvegardeBase;
use Blobora\Core\Infrastructure\Persistence\AuteursConfianceDepot;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\EtatModulesDepot;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\Migrateur;
use Blobora\Core\Infrastructure\Persistence\MisesAJourDepot;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Module\Extensions;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\MiseAJour\Secours;
use Blobora\Core\Service\MiseAJour\MisesAJour;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Tests\Support\BaseDeTest;
use Blobora\Tests\Support\PortailInstalle;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Psr\Log\NullLogger;

/**
 * Mise à jour du portail de bout en bout, sur un portail factice (docs/specifications/mises-a-jour.md
 * §7, §8, §17) : réussite, archive refusée, échec après le remplacement du code avec retour complet,
 * retour à la version précédente avec réinsertion du journal (§9.2), sauvegardes (§9.1).
 */
#[RequiresPhpExtension('zip')]
#[RequiresPhpExtension('sodium')]
final class MisesAJourTest extends PortailInstalle
{
    private const PHRASE = 'phrase de test assez longue';
    private const NOUVELLE = '9.0.0';
    private const ADRESSE = 'https://exemple.org/v9.0.0/blobora-9.0.0.zip';

    private string $dossier;

    private string $site;

    private string $migrations;

    /** @var array{fichier: string, cle_publique: string} */
    private array $cle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dossier = sys_get_temp_dir().'/maj-'.bin2hex(random_bytes(4));
        $this->site = $this->dossier.'/site';
        $this->migrations = $this->dossier.'/migrations';
        mkdir($this->migrations, 0o777, true);
        foreach (glob(\dirname(__DIR__, 3).'/migrations/core/*.sql') ?: [] as $migration) {
            copy($migration, $this->migrations.'/'.basename($migration));
        }
        $this->ecrire($this->site, [
            'public/index.php' => '<?php // ancien', 'public/assets/ancien.css' => 'a{}', 'src/Core/noyau.json' => json_encode(['id' => 'core', 'version' => '1.19.0']),
            'src/Core/Ancien.php' => '<?php', 'src/Modules/Stock/module.json' => '{"id":"stock"}', 'templates/core/page.twig' => 'ancienne page',
            'vendor/autoload.php' => '<?php', 'var/config.php' => '<?php return [];', 'var/uploads/photo.webp' => 'photo', 'extensions/tiers/module.json' => '{}',
        ]);
        $this->cle = SignatureCatalogue::generer(self::PHRASE);
        ClientHttpEnregistre::$fichiers = [];
    }

    protected function tearDown(): void
    {
        ClientHttpEnregistre::$fichiers = [];
        Secours::supprimer($this->dossier);
        parent::tearDown();
    }

    /** @param array<string, string|false> $fichiers */
    private function ecrire(string $racine, array $fichiers): void
    {
        foreach ($fichiers as $chemin => $contenu) {
            @mkdir(\dirname($racine.'/'.$chemin), 0o777, true);
            file_put_contents($racine.'/'.$chemin, (string) $contenu);
        }
    }

    /** Archive du portail 9.0.0, signée par la clé donnée (celle du projet par défaut). */
    private function archive(?string $fichierCle = null): string
    {
        $source = $this->dossier.'/construction/blobora-'.self::NOUVELLE;
        Secours::supprimer(\dirname($source));
        $this->ecrire($source, [
            'public/index.php' => '<?php // nouveau', 'src/Core/noyau.json' => json_encode(['id' => 'core', 'version' => self::NOUVELLE]),
            'src/Core/Nouveau.php' => '<?php', 'src/Modules/README.md' => 'modules à part', 'templates/core/page.twig' => 'nouvelle page',
            'vendor/autoload.php' => '<?php // nouveau', 'var/.htaccess' => 'Require all denied', 'extensions/.htaccess' => 'Require all denied', 'LICENSE' => 'AGPL',
        ]);
        file_put_contents($source.'/'.SignatureModule::FICHIER, SignatureModule::signer($source, 'core', self::NOUVELLE, $fichierCle ?? $this->cle['fichier'], self::PHRASE));
        $archive = $this->dossier.'/blobora-'.self::NOUVELLE.'.zip';
        PublicationArchives::compresser($source, $archive);
        ClientHttpEnregistre::$fichiers[self::ADRESSE] = $archive;

        return $archive;
    }

    /** @param array<string, array<string, mixed>> $composants */
    private function catalogueDe(array $composants): CatalogueVersions
    {
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return CatalogueVersions::lire((string) json_encode([
            'format' => 1, 'sequence' => 1, 'publie_le' => $maintenant->format('Y-m-d\TH:i:s\Z'), 'expire_le' => $maintenant->modify('+30 days')->format('Y-m-d\TH:i:s\Z'),
            'composants' => $composants,
        ]), $maintenant, null);
    }

    /** Dossier d'un module minimal (module.json, Module.php, icône). */
    private function ecrireModule(string $dossier, string $nom, string $version, string $noyau): void
    {
        $id = strtolower($nom);
        $this->ecrire($dossier, [
            'module.json' => json_encode(['id' => $id, 'version' => $version, 'nom' => $nom, 'description' => 'Module d\'essai', 'icone' => 'icone.svg',
                'auteur' => ['nom' => 'Essai'], 'licence' => 'AGPL-3.0-or-later', 'noyau' => $noyau, 'contrat' => 1]),
            'Module.php' => '<?php namespace Blobora\\Modules\\'.$nom.'; final class Module extends \\Blobora\\Core\\Kernel\\Module\\ModuleAbstrait {}',
            'icone.svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><circle cx="24" cy="24" r="20" fill="#1f6b45"/></svg>',
            'versions.json' => '[]',
            'migrations/.gitkeep' => '',
            'Aide/'.$version.'.txt' => 'version '.$version,
        ]);
    }

    /**
     * Archive signée d'un module, servie à l'adresse renvoyée.
     *
     * @return array<string, mixed> entrée du catalogue
     */
    private function archiveModule(string $nom, string $version, string $noyau): array
    {
        $source = $this->dossier.'/construction-'.$nom.'-'.$version.'/'.$nom;
        $this->ecrireModule($source, $nom, $version, $noyau);
        file_put_contents($source.'/'.SignatureModule::FICHIER, SignatureModule::signer($source, strtolower($nom), $version, $this->cle['fichier'], self::PHRASE));
        $archive = $this->dossier.'/blobora-'.strtolower($nom).'-'.$version.'.zip';
        PublicationArchives::compresser($source, $archive);
        $adresse = 'https://exemple.org/'.basename($archive);
        ClientHttpEnregistre::$fichiers[$adresse] = $archive;

        return ['version' => $version, 'noyau' => $noyau, 'officiel' => true, 'nom' => $nom, 'archive' => $adresse, 'sha256' => hash_file('sha256', $archive), 'taille' => filesize($archive)];
    }

    /** Registre du portail factice : le module installé, actif. */
    private function registre(string $id): ModuleRegistry
    {
        $registre = ModuleRegistry::decouvrir($this->site.'/src/Modules');
        $registre->activer([$id], '1.19.0');

        return $registre;
    }

    private function catalogue(string $archive, ?string $empreinte = null): CatalogueVersions
    {
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return CatalogueVersions::lire((string) json_encode([
            'format' => 1, 'sequence' => 1, 'publie_le' => $maintenant->format('Y-m-d\TH:i:s\Z'), 'expire_le' => $maintenant->modify('+30 days')->format('Y-m-d\TH:i:s\Z'),
            'composants' => ['core' => ['version' => self::NOUVELLE, 'archive' => self::ADRESSE, 'sha256' => $empreinte ?? hash_file('sha256', $archive), 'taille' => filesize($archive)]],
        ]), $maintenant, null);
    }

    private function service(?ModuleRegistry $modules = null): MisesAJour
    {
        $connexion = new Connexion(BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse());
        $journal = new JournalWriter($connexion);
        $utilisateurs = new UtilisateurDepot($connexion);

        return new MisesAJour(
            $this->site,
            true,
            new ClientHttpEnregistre($this->dossier.'/http.jsonl'),
            $connexion,
            new Migrateur($connexion, ['core' => $this->migrations]),
            new EtatModulesDepot($connexion, $journal),
            $modules ?? new ModuleRegistry(),
            new ParametreDepot($connexion, $journal),
            new MisesAJourDepot($connexion, $journal, $utilisateurs),
            $utilisateurs,
            $this->cle['cle_publique'],
            new NullLogger(),
            new AuteursConfianceDepot($connexion, $journal),
        );
    }

    /** @return array{statut: string, etape: string, faites: list<string>, erreur: ?string, secours: ?string} */
    private function conduire(MisesAJour $service, string $uuid, string $jeton, ?\Closure $avant = null): array
    {
        for ($i = 0; $i < 100; ++$i) {
            $etat = Secours::lireJson($service->dossier($uuid).'/etat.json');
            if (null !== $avant && null !== $etat) {
                $avant((string) $etat['etape']);
            }
            $reponse = $service->avancer($uuid, $jeton);
            if ('continuer' !== $reponse['statut']) {
                return $reponse;
            }
        }
        self::fail('l\'opération ne se termine pas');
    }

    private function administrateur(): \Blobora\Core\Domain\Securite\Utilisateur
    {
        return (new UtilisateurDepot(new Connexion(BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse())))->parId($this->idDe(self::ADMIN))
            ?? throw new \LogicException('administrateur absent');
    }

    public function testMiseAJourReussie(): void
    {
        $service = $this->service();
        $archive = $this->archive();
        $annonces = MisesAJour::annonces($this->catalogue($archive)->composants);
        self::assertFalse(MisesAJour::bloque($service->controles($service->plan($annonces, ['core'])['composants'], $annonces)));
        $operation = $service->lancer($this->administrateur(), $this->catalogue($archive));

        $etapes = [];
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton'], static function (string $etape) use (&$etapes): void {
            $etapes[] = $etape;
        });

        self::assertSame('terminee', $reponse['statut'], (string) $reponse['erreur']);
        self::assertSame(MisesAJour::ETAPES, array_values(array_unique($etapes)));
        self::assertSame(self::NOUVELLE, $service->versionInstallee());
        self::assertSame('<?php // nouveau', file_get_contents($this->site.'/public/index.php'));
        self::assertFileDoesNotExist($this->site.'/public/assets/ancien.css', 'remplacement complet');
        self::assertFileExists($this->site.'/src/Core/Nouveau.php');
        self::assertFileDoesNotExist($this->site.'/src/Core/Ancien.php');
        self::assertSame('{"id":"stock"}', file_get_contents($this->site.'/src/Modules/Stock/module.json'), 'modules gardés');
        self::assertSame('photo', file_get_contents($this->site.'/var/uploads/photo.webp'), 'var/ jamais touché');
        self::assertFileExists($this->site.'/extensions/tiers/module.json');
        self::assertFileDoesNotExist($this->site.'/var/maintenance.json', 'sorti de maintenance');
        self::assertFileDoesNotExist($this->site.'/var/mises-a-jour/en-cours.json');
        self::assertFileDoesNotExist($this->site.'/var/mises-a-jour/verrou');
        $sauvegarde = $this->site.'/var/sauvegardes/'.$operation['uuid'];
        self::assertFileExists($sauvegarde.'/base.sql.gz');
        self::assertStringContainsString('1.19.0', (string) file_get_contents($sauvegarde.'/code/src/Core/noyau.json'));
        self::assertNull($service->enCours());

        $ligne = $this->pdo->query("SELECT statut, retour_possible_jusqu_au, JSON_UNQUOTE(JSON_EXTRACT(plan, '$.core.apres')) AS apres FROM mises_a_jour")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('terminee', $ligne['statut']);
        self::assertSame(self::NOUVELLE, $ligne['apres']);
        self::assertNotNull($ligne['retour_possible_jusqu_au']);
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE entite_type = 'mise_a_jour' AND type_evenement = 'mise_a_jour_terminee' AND nouvelle_valeur = '9.0.0'")->fetchColumn());

        // Une seconde opération ne rejoue rien : le jeton ne sert plus qu'à lire le résultat.
        self::assertSame('terminee', $service->avancer($operation['uuid'], $operation['jeton'])['statut']);
    }

    public function testArchiveRefuseeSansRienChanger(): void
    {
        $service = $this->service();
        $archive = $this->archive();
        $operation = $service->lancer($this->administrateur(), $this->catalogue($archive, str_repeat('0', 64)));
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton']);

        self::assertSame('echec', $reponse['statut']);
        self::assertStringContainsString('empreinte', (string) $reponse['erreur']);
        self::assertSame('1.19.0', $service->versionInstallee());
        self::assertFileDoesNotExist($this->site.'/var/maintenance.json');
        self::assertFileDoesNotExist($this->site.'/var/mises-a-jour/verrou', 'une nouvelle opération est possible');
        self::assertSame('echouee', $this->pdo->query('SELECT statut FROM mises_a_jour')->fetchColumn());
    }

    public function testSignatureDUneAutreCleRefusee(): void
    {
        $service = $this->service();
        $autre = SignatureCatalogue::generer(self::PHRASE);
        $archive = $this->archive($autre['fichier']);
        $operation = $service->lancer($this->administrateur(), $this->catalogue($archive));
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton']);

        self::assertSame('echec', $reponse['statut']);
        self::assertStringContainsString('signature', (string) $reponse['erreur']);
        self::assertSame('<?php // ancien', file_get_contents($this->site.'/public/index.php'));
    }

    public function testEchecApresLeRemplacementRemetBaseEtCode(): void
    {
        $service = $this->service();
        $archive = $this->archive();
        $this->pdo->exec("INSERT INTO parametres (cle, valeur) VALUES ('essai.marque', '\"avant\"')");
        $operation = $service->lancer($this->administrateur(), $this->catalogue($archive));

        // La nouvelle version apporte une migration qui casse à mi-chemin.
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton'], function (string $etape): void {
            if ('migrer' === $etape && !is_file($this->migrations.'/9999_casse.sql')) {
                file_put_contents($this->migrations.'/9999_casse.sql', "CREATE TABLE essai_casse (id INT);\nUPDATE parametres SET valeur = '\"apres\"' WHERE cle = 'essai.marque';\nCECI N'EST PAS DU SQL;\n");
            }
        });
        self::assertSame('retour', $reponse['statut']);
        self::assertSame(Secours::CHEMIN, $reponse['secours']);
        self::assertSame('<?php // nouveau', file_get_contents($this->site.'/public/index.php'), 'le secours remettra le code');

        // La page de secours conduit le retour : base d'abord, code ensuite.
        $dossier = $service->dossier($operation['uuid']);
        $etat = Secours::lireJson($dossier.'/etat.json') ?? [];
        for ($i = 0; $i < 50 && 'retour' === $etat['statut']; ++$i) {
            $etat = Secours::avancerRetour($this->site, $dossier, $etat, $this->pdo);
        }
        self::assertSame('echouee', $etat['statut']);
        self::assertSame('<?php // ancien', file_get_contents($this->site.'/public/index.php'));
        self::assertFileExists($this->site.'/src/Core/Ancien.php');
        self::assertSame('1.19.0', $service->versionInstallee());
        self::assertSame('"avant"', $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'essai.marque'")->fetchColumn(), 'base restaurée');
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'essai_casse'")->fetchColumn(), 'table créée par la mise à jour supprimée');
        self::assertFileDoesNotExist($this->site.'/var/maintenance.json');

        // L'opération terminée par le secours est reportée dans l'historique par la tâche quotidienne.
        unlink($this->migrations.'/9999_casse.sql');
        self::assertSame(1, $service->entretenir(new \DateTimeImmutable())['rattrapees']);
        self::assertSame('echouee', $this->pdo->query('SELECT statut FROM mises_a_jour')->fetchColumn());
    }

    public function testLesControlesBloquent(): void
    {
        $service = $this->service();
        $archive = $this->archive();
        mkdir($this->site.'/.git');
        $annonces = MisesAJour::annonces($this->catalogue($archive)->composants);
        $controles = $service->controles($service->plan($annonces, ['core'])['composants'], $annonces);
        self::assertTrue(MisesAJour::bloque($controles));
        self::assertFalse($controles[0]['ok'], 'installation par Git');
        $this->expectException(OperationRefusee::class);
        $service->lancer($this->administrateur(), $this->catalogue($archive));
    }

    public function testLaSauvegardeSeRejoueALIdentique(): void
    {
        $this->pdo->exec('CREATE TABLE essai_texte (id INT PRIMARY KEY, t TEXT NULL, b BLOB NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $texte = "ligne 1\nligne 2 ;\r\navec « guillemets », ' apostrophe, \\ antislash et \0 nul;";
        $binaire = random_bytes(512);
        $insertion = $this->pdo->prepare('INSERT INTO essai_texte (id, t, b) VALUES (?, ?, ?)');
        $insertion->execute([1, $texte, $binaire]);
        $insertion->execute([2, null, null]);
        for ($i = 3; $i < 450; ++$i) {
            $insertion->execute([$i, 'ligne '.$i, null]); // plusieurs instructions INSERT
        }
        $fichier = $this->dossier.'/base.sql.gz';
        $sauvegarde = new SauvegardeBase($this->pdo);
        $curseur = [];
        $tranches = 0;
        do {
            $curseur = $sauvegarde->exporterTranche($fichier, $curseur, 0.0);
            ++$tranches;
        } while (!$curseur['fini']);
        self::assertGreaterThan(1, $tranches, 'sauvegarde découpée en tranches');

        $this->pdo->exec("UPDATE essai_texte SET t = 'modifié' WHERE id = 1");
        $this->pdo->exec('DELETE FROM essai_texte WHERE id > 100');
        $this->pdo->exec('CREATE TABLE essai_apres (id INT)');
        $position = 0;
        while (null !== ($position = Secours::restaurerTranche($this->pdo, $fichier, $position, 0.0))) {
        }
        $ligne = $this->pdo->query('SELECT t, b FROM essai_texte WHERE id = 1')->fetch(\PDO::FETCH_ASSOC);
        self::assertSame($texte, $ligne['t']);
        self::assertSame($binaire, $ligne['b']);
        self::assertNull($this->pdo->query('SELECT t FROM essai_texte WHERE id = 2')->fetchColumn() ?: null);
        self::assertSame(449, (int) $this->pdo->query('SELECT COUNT(*) FROM essai_texte')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'essai_apres'")->fetchColumn());
        $this->pdo->exec('DROP TABLE essai_texte');
    }

    public function testMettreAJourUnModuleSeul(): void
    {
        $nom = 'Essai'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8);
        $id = strtolower($nom);
        $this->ecrireModule($this->site.'/src/Modules/'.$nom, $nom, '1.0.0', '>=1.19 <2');
        $service = $this->service($this->registre($id));
        $catalogue = $this->catalogueDe([$id => $this->archiveModule($nom, '1.1.0', '>=1.19 <2')]);

        $operation = $service->lancer($this->administrateur(), $catalogue, [$id]);
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton']);

        self::assertSame('terminee', $reponse['statut'], (string) $reponse['erreur']);
        self::assertSame('1.1.0', json_decode((string) file_get_contents($this->site.'/src/Modules/'.$nom.'/module.json'), true)['version']);
        self::assertFileDoesNotExist($this->site.'/src/Modules/'.$nom.'/Aide/1.0.0.txt', 'module remplacé en entier');
        self::assertSame('<?php // ancien', file_get_contents($this->site.'/public/index.php'), 'portail pas touché');
        self::assertSame('{"id":"stock"}', file_get_contents($this->site.'/src/Modules/Stock/module.json'), 'les autres modules non plus');
        self::assertFileExists($this->site.'/var/sauvegardes/'.$operation['uuid'].'/code/src/Modules/'.$nom.'/Aide/1.0.0.txt');
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE type_evenement = 'mise_a_jour_terminee' AND champ = 'version.{$id}' AND nouvelle_valeur = '1.1.0'")->fetchColumn());
    }

    public function testMettreAJourUnModuleDontLeDossierAUnTraitDeSoulignement(): void
    {
        // Comme Vestiaire_enfants (identifiant vestiaire_enfants) : le dossier suit l'identifiant.
        $nom = 'Essai_'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8);
        $id = strtolower($nom);
        $this->ecrireModule($this->site.'/src/Modules/'.$nom, $nom, '1.0.0', '>=1.19 <2');
        $service = $this->service($this->registre($id));
        $operation = $service->lancer($this->administrateur(), $this->catalogueDe([$id => $this->archiveModule($nom, '1.1.0', '>=1.19 <2')]), [$id]);
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton']);

        self::assertSame('terminee', $reponse['statut'], (string) $reponse['erreur']);
        self::assertSame('1.1.0', json_decode((string) file_get_contents($this->site.'/src/Modules/'.$nom.'/module.json'), true)['version']);
    }

    public function testInstallerUnModuleOfficiel(): void
    {
        $nom = 'Nouveau'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8);
        $id = strtolower($nom);
        $service = $this->service();
        $catalogue = $this->catalogueDe([$id => $this->archiveModule($nom, '1.0.0', '>=1.19 <2')]);

        $operation = $service->lancer($this->administrateur(), $catalogue, [$id]);
        self::assertSame('installation', Secours::lireJson($service->dossier($operation['uuid']).'/etat.json')['type'] ?? null);
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton']);

        self::assertSame('terminee', $reponse['statut'], (string) $reponse['erreur']);
        self::assertFileExists($this->site.'/src/Modules/'.$nom.'/Module.php');
        self::assertSame('valide', SignatureModule::verifier($this->site.'/src/Modules/'.$nom, $id, '1.0.0')['etat']);
        self::assertSame('installation', $this->pdo->query('SELECT type FROM mises_a_jour')->fetchColumn());
    }

    public function testUnModuleQuiDemandeLeNouveauPortailLEntraine(): void
    {
        $nom = 'Essai'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8);
        $id = strtolower($nom);
        $this->ecrireModule($this->site.'/src/Modules/'.$nom, $nom, '1.0.0', '>=1.19 <2');
        $service = $this->service($this->registre($id));
        $archive = $this->archive();
        $catalogue = $this->catalogueDe([
            'core' => ['version' => self::NOUVELLE, 'archive' => self::ADRESSE, 'sha256' => hash_file('sha256', $archive), 'taille' => filesize($archive)],
            $id => $this->archiveModule($nom, '2.0.0', '>=9.0 <10'),
        ]);
        $annonces = MisesAJour::annonces($catalogue->composants);
        self::assertSame(['core', $id], array_keys($service->plan($annonces, [$id])['composants']), 'le portail est ajouté, et passe en premier');

        $operation = $service->lancer($this->administrateur(), $catalogue, [$id]);
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton']);

        self::assertSame('terminee', $reponse['statut'], (string) $reponse['erreur']);
        self::assertSame(self::NOUVELLE, $service->versionInstallee());
        self::assertSame('2.0.0', json_decode((string) file_get_contents($this->site.'/src/Modules/'.$nom.'/module.json'), true)['version']);
    }

    public function testLAssistantInstalleLesModulesChoisisEtLeursDependances(): void
    {
        $base = 'Base'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8);
        $haut = 'Haut'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8);
        $annonceHaut = $this->archiveModule($haut, '1.0.0', '>=1.0 <99');
        $catalogue = (string) json_encode([
            'format' => 1, 'sequence' => 1, 'publie_le' => gmdate('Y-m-d\\TH:i:s\\Z'), 'expire_le' => gmdate('Y-m-d\\TH:i:s\\Z', time() + 86400),
            'composants' => [
                strtolower($base) => $this->archiveModule($base, '1.0.0', '>=1.0 <99'),
                strtolower($haut) => $annonceHaut + ['dependances' => [strtolower($base) => '>=1.0']],
            ],
        ]);
        $signature = SignatureCatalogue::signer($catalogue, $this->cle['fichier'], self::PHRASE);
        ClientHttpEnregistre::$simulateur = static fn (string $methode, string $url): array => match ($url) {
            'https://catalogue.example/catalogue.json' => [200, $catalogue],
            'https://catalogue.example/catalogue.json.sig' => [200, $signature],
            default => [404, ''],
        };
        try {
            $distants = new \Blobora\Core\Service\MiseAJour\InstallationModules($this->site, new ClientHttpEnregistre($this->dossier.'/http.jsonl'), ['https://catalogue.example/catalogue.json'], $this->cle['cle_publique']);
            $lu = $distants->catalogue();
            self::assertCount(2, \Blobora\Core\Service\MiseAJour\InstallationModules::proposes($lu, []));

            $installes = $distants->installer($lu, [strtolower($haut)], ['stock']);
        } finally {
            ClientHttpEnregistre::$simulateur = null;
        }
        self::assertEqualsCanonicalizing([strtolower($base), strtolower($haut)], $installes, 'la dépendance vient avec');
        self::assertFileExists($this->site.'/src/Modules/'.$haut.'/Module.php');
        self::assertFileExists($this->site.'/src/Modules/'.$base.'/Module.php');
        self::assertSame([], glob($this->site.'/var/mises-a-jour/installation-*') ?: [], 'dossier de travail nettoyé');
    }

    /** Mise à jour 1.19.0 → 9.0.0 réussie, puis des saisies : retourne l'uuid de l'opération. */
    private function miseAJourPuisSaisies(MisesAJour $service): string
    {
        $this->pdo->exec("INSERT INTO parametres (cle, valeur) VALUES ('essai.marque', '\"avant\"')");
        $archive = $this->archive();
        $operation = $service->lancer($this->administrateur(), $this->catalogue($archive));
        self::assertSame('terminee', $this->conduire($service, $operation['uuid'], $operation['jeton'])['statut']);

        // Des saisies après la mise à jour, dont un compte créé depuis.
        $connexion = new Connexion(BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse());
        $nouveau = $this->creerCompte('arrive-apres', Role::Contributeur);
        $auteurNouveau = (new UtilisateurDepot($connexion))->parId($nouveau);
        $connexion->transaction(function () use ($connexion, $auteurNouveau): void {
            $connexion->pdo()->exec("UPDATE parametres SET valeur = '\"apres\"' WHERE cle = 'essai.marque'");
            $journal = new JournalWriter($connexion);
            $journal->ecrire($this->administrateur(), 'parametre', 'modification', ['entite_code' => 'essai.marque', 'ancienne' => 'avant', 'nouvelle' => 'apres']);
            $journal->ecrire($auteurNouveau, 'tiers', 'creation', ['entite_code' => 'T-essai']);
        });

        return $operation['uuid'];
    }

    public function testRevenirALaVersionPrecedente(): void
    {
        $service = $this->service();
        $origine = $this->miseAJourPuisSaisies($service);
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $idModification = (int) $this->pdo->query("SELECT id FROM journal WHERE entite_type = 'parametre' AND entite_code = 'essai.marque'")->fetchColumn();
        $nouveau = $this->idDe('arrive-apres');

        $retour = $service->retourPossible($maintenant);
        self::assertNotNull($retour);
        self::assertSame($origine, $retour['uuid']);
        self::assertSame(['avant' => '1.19.0', 'apres' => self::NOUVELLE, 'nom' => null], $retour['plan']['core']);
        self::assertSame(1, $retour['perte']['parametre'] ?? null, 'ce qui sera perdu, tiré du journal');
        self::assertSame(1, $retour['perte']['tiers'] ?? null);
        self::assertArrayNotHasKey(MisesAJour::TYPE_JOURNAL, $retour['perte'], 'les lignes de la mise à jour elle-même ne comptent pas');
        self::assertFalse(MisesAJour::bloque($service->controlesRetour($retour)));

        $operation = $service->lancerRetour($this->administrateur(), $origine, $maintenant);
        $etapes = [];
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton'], static function (string $etape) use (&$etapes): void {
            $etapes[] = $etape;
        });

        self::assertSame('terminee', $reponse['statut'], (string) $reponse['erreur']);
        self::assertSame(\array_slice(MisesAJour::ETAPES_RETOUR, 0, -1), array_values(array_unique($etapes)));
        self::assertSame(MisesAJour::ETAPES_RETOUR, $reponse['faites']);
        // Le code d'avant, en entier : ce que la mise à jour avait ajouté est retiré.
        self::assertSame('1.19.0', $service->versionInstallee());
        self::assertSame('<?php // ancien', file_get_contents($this->site.'/public/index.php'));
        self::assertSame('a{}', file_get_contents($this->site.'/public/assets/ancien.css'));
        self::assertFileExists($this->site.'/src/Core/Ancien.php');
        self::assertFileDoesNotExist($this->site.'/src/Core/Nouveau.php');
        self::assertFileDoesNotExist($this->site.'/LICENSE', 'entrée ajoutée par la mise à jour retirée');
        self::assertSame('photo', file_get_contents($this->site.'/var/uploads/photo.webp'), 'var/ jamais touché');
        self::assertSame('{"id":"stock"}', file_get_contents($this->site.'/src/Modules/Stock/module.json'));
        self::assertFileDoesNotExist($this->site.'/var/maintenance.json');
        self::assertFileDoesNotExist($this->site.'/var/mises-a-jour/verrou');
        // La base d'avant : les données métier reviennent, le compte créé depuis disparaît.
        self::assertSame('"avant"', $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'essai.marque'")->fetchColumn());
        self::assertSame(0, $this->idDe('arrive-apres'));
        // Le journal, lui, ne perd rien : mêmes lignes, mêmes identifiants, auteur disparu noté.
        self::assertSame($idModification, (int) $this->pdo->query("SELECT id FROM journal WHERE entite_type = 'parametre' AND entite_code = 'essai.marque'")->fetchColumn());
        $ligne = $this->pdo->query("SELECT utilisateur_id, contexte FROM journal WHERE entite_type = 'tiers' AND entite_code = 'T-essai'")->fetch(\PDO::FETCH_ASSOC);
        self::assertNull($ligne['utilisateur_id']);
        self::assertSame($nouveau, json_decode((string) $ligne['contexte'], true)['utilisateur_absent'] ?? null);
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE type_evenement = 'mise_a_jour_terminee' AND nouvelle_valeur = '9.0.0'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE type_evenement = 'retour_version_precedente' AND ancienne_valeur = '9.0.0' AND nouvelle_valeur = '1.19.0'")->fetchColumn());
        // Historique : la mise à jour est « revenue », le retour est enregistré, et un seul niveau de retour.
        self::assertSame('revenue', $this->pdo->query("SELECT statut FROM mises_a_jour WHERE uuid = '{$origine}'")->fetchColumn());
        self::assertSame(['retour', 'terminee'], $this->pdo->query("SELECT type, statut FROM mises_a_jour WHERE uuid = '{$operation['uuid']}'")->fetch(\PDO::FETCH_NUM));
        self::assertNull($service->retourPossible($maintenant));
        self::assertDirectoryDoesNotExist($this->site.'/var/sauvegardes/'.$origine, 'sauvegarde défaite utilisée');
        self::assertFileExists($this->site.'/var/sauvegardes/'.$operation['uuid'].'/code/src/Core/Nouveau.php', 'état d\'avant le retour gardé');
        $this->expectException(OperationRefusee::class);
        $service->lancerRetour($this->administrateur(), $origine, $maintenant);
    }

    public function testUnRetourQuiEchoueRemetTout(): void
    {
        $service = $this->service();
        $origine = $this->miseAJourPuisSaisies($service);
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $operation = $service->lancerRetour($this->administrateur(), $origine, $maintenant);

        // Les lignes à réinsérer disparaissent : la base a déjà été remplacée, le retour doit tout défaire.
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton'], function (string $etape) use ($service, $operation): void {
            if ('reinserer' === $etape) {
                @unlink($service->dossier($operation['uuid']).'/reinsertion.json');
            }
        });
        self::assertSame('retour', $reponse['statut']);
        $dossier = $service->dossier($operation['uuid']);
        $etat = Secours::lireJson($dossier.'/etat.json') ?? [];
        for ($i = 0; $i < 50 && 'retour' === $etat['statut']; ++$i) {
            $etat = Secours::avancerRetour($this->site, $dossier, $etat, $this->pdo);
        }
        self::assertSame('echouee', $etat['statut']);
        self::assertSame(self::NOUVELLE, $service->versionInstallee(), 'code jamais touché');
        self::assertSame('"apres"', $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'essai.marque'")->fetchColumn(), 'saisies d\'après la mise à jour revenues');
        self::assertNotSame(0, $this->idDe('arrive-apres'));
        self::assertFileDoesNotExist($this->site.'/var/maintenance.json');

        // Le retour échoué est reporté ; on peut réessayer, la sauvegarde de la mise à jour est intacte.
        self::assertSame(1, $service->entretenir($maintenant)['rattrapees']);
        self::assertSame('echouee', $this->pdo->query("SELECT statut FROM mises_a_jour WHERE uuid = '{$operation['uuid']}'")->fetchColumn());
        self::assertSame($origine, $service->retourPossible($maintenant)['uuid'] ?? null);
        $nouvel = $service->lancerRetour($this->administrateur(), $origine, $maintenant);
        self::assertSame('terminee', $this->conduire($service, $nouvel['uuid'], $nouvel['jeton'])['statut']);
        self::assertSame('1.19.0', $service->versionInstallee());
    }

    public function testRetourImpossibleApresUneAutreOperationOuSansSauvegarde(): void
    {
        $service = $this->service();
        $origine = $this->miseAJourPuisSaisies($service);
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        self::assertNotNull($service->retourPossible($maintenant));
        self::assertNull($service->retourPossible($maintenant->modify('+8 days')), 'plus de 7 jours');

        // La sauvegarde supprimée depuis Maintenance : plus de retour, et c'est journalisé.
        $sauvegardes = $service->sauvegardes();
        self::assertSame($origine, $sauvegardes[0]['uuid']);
        self::assertTrue($sauvegardes[0]['base']);
        self::assertGreaterThan(0, $sauvegardes[0]['octets']);
        self::assertNotNull($service->baseSauvegardee($origine));
        $service->supprimerSauvegarde($this->administrateur(), $origine);
        self::assertDirectoryDoesNotExist($this->site.'/var/sauvegardes/'.$origine);
        self::assertNull($service->retourPossible($maintenant));
        self::assertNull($this->pdo->query("SELECT sauvegarde FROM mises_a_jour WHERE uuid = '{$origine}'")->fetchColumn() ?: null);
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM journal WHERE type_evenement = 'sauvegarde_supprimee' AND entite_code = '{$origine}'")->fetchColumn());
        self::assertNull($service->baseSauvegardee($origine));
    }

    public function testRevenirSurLInstallationDUnModule(): void
    {
        $nom = 'Retire'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8);
        $id = strtolower($nom);
        $service = $this->service();
        $operation = $service->lancer($this->administrateur(), $this->catalogueDe([$id => $this->archiveModule($nom, '1.0.0', '>=1.19 <2')]), [$id]);
        self::assertSame('terminee', $this->conduire($service, $operation['uuid'], $operation['jeton'])['statut']);
        self::assertFileExists($this->site.'/src/Modules/'.$nom.'/Module.php');

        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $retour = $service->retourPossible($maintenant);
        self::assertSame('installation', $retour['type'] ?? null);
        self::assertNull($retour['plan'][$id]['avant']);
        $operationRetour = $service->lancerRetour($this->administrateur(), $operation['uuid'], $maintenant);
        self::assertSame('terminee', $this->conduire($service, $operationRetour['uuid'], $operationRetour['jeton'])['statut']);

        self::assertDirectoryDoesNotExist($this->site.'/src/Modules/'.$nom, 'module installé par l\'opération retiré');
        self::assertFileExists($this->site.'/var/sauvegardes/'.$operationRetour['uuid'].'/code/src/Modules/'.$nom.'/Module.php');
        self::assertSame('<?php // ancien', file_get_contents($this->site.'/public/index.php'), 'portail pas touché');
    }

    // ------------------------------------------------------------------ Phase 53 : modules d'autres auteurs, téléversement

    /**
     * Clé de l'auteur d'essai, approuvée dans Auteurs de confiance.
     *
     * @return array{fichier: string, cle_publique: string}
     */
    private function auteurApprouve(): array
    {
        $cle = SignatureCatalogue::generer(self::PHRASE);
        $connexion = new Connexion(BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse());
        (new AuteursConfianceDepot($connexion, new JournalWriter($connexion)))->ajouter('La Rustine', $cle['cle_publique'], $this->administrateur());

        return $cle;
    }

    /** Dossier d'un module d'un autre auteur : extensions/<id>/ avec module.json et src/Module.php. */
    private function ecrireTiers(string $dossier, string $id, string $version, string $clePublique, string $noyau = '>=1.19 <2'): void
    {
        $espace = 'EssaiTiers\\'.ucfirst($id).'\\';
        $this->ecrire($dossier, [
            'module.json' => json_encode(['id' => $id, 'version' => $version, 'nom' => 'Module '.$id, 'description' => 'Module d\'un autre auteur', 'icone' => 'icone.svg',
                'auteur' => ['nom' => 'La Rustine'], 'licence' => 'AGPL-3.0-or-later', 'noyau' => $noyau, 'contrat' => 1, 'espace_de_noms' => $espace, 'cle_publique' => $clePublique]),
            'src/Module.php' => '<?php namespace '.rtrim($espace, '\\').'; final class Module extends \\Blobora\\Core\\Kernel\\Module\\ModuleAbstrait {}',
            'icone.svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><circle cx="24" cy="24" r="20" fill="#1f6b45"/></svg>',
            'Aide/'.$version.'.txt' => 'version '.$version,
        ]);
    }

    /**
     * @param array{fichier: string, cle_publique: string} $cle clé qui signe l'archive
     * @param array{fichier: string, cle_publique: string}|null $cleManifeste clé annoncée par le manifeste (par défaut, la même)
     *
     * @return string archive signée (dossier racine <id>/)
     */
    private function archiveTiers(string $id, string $version, array $cle, ?array $cleManifeste = null): string
    {
        $source = $this->dossier.'/construction-'.$id.'-'.$version.'-'.bin2hex(random_bytes(3)).'/'.$id;
        $this->ecrireTiers($source, $id, $version, ($cleManifeste ?? $cle)['cle_publique']);
        file_put_contents($source.'/'.SignatureModule::FICHIER, SignatureModule::signer($source, $id, $version, $cle['fichier'], self::PHRASE));
        $archive = $this->dossier.'/'.$id.'-'.$version.'-'.bin2hex(random_bytes(3)).'.zip';
        PublicationArchives::compresser($source, $archive);

        return $archive;
    }

    /** @return array<string, mixed> entrée du catalogue de l'auteur */
    private function entreeCatalogue(string $archive, string $version): array
    {
        $adresse = 'https://auteur.example/'.basename($archive);
        ClientHttpEnregistre::$fichiers[$adresse] = $archive;

        return ['version' => $version, 'noyau' => '>=1.19 <2', 'archive' => $adresse, 'sha256' => hash_file('sha256', $archive), 'taille' => filesize($archive)];
    }

    /** Registre avec le module de l'autre auteur installé et accepté dans sa version. */
    private function registreTiers(string $id, string $version): ModuleRegistry
    {
        $registre = new ModuleRegistry();
        $registre->ajouterExtensions(new Extensions($this->site.'/extensions'), [$id => $version], true);
        $connexion = new Connexion(BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse());
        (new EtatModulesDepot($connexion, new JournalWriter($connexion)))->accepterTiers($id, $version, $this->administrateur());

        return $registre;
    }

    public function testMettreAJourUnModuleDUnAutreAuteur(): void
    {
        $auteur = $this->auteurApprouve();
        $id = 'tiers'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8);
        $this->ecrireTiers($this->site.'/extensions/'.$id, $id, '1.0.0', $auteur['cle_publique']);
        $service = $this->service($this->registreTiers($id, '1.0.0'));
        self::assertSame('La Rustine', $service->tiersInstalle($id)['auteur'] ?? null);
        $catalogue = $this->catalogueDe([$id => $this->entreeCatalogue($this->archiveTiers($id, '1.1.0', $auteur), '1.1.0')]);
        $annonces = MisesAJour::annonces($catalogue->composants);
        self::assertSame([], $service->planTiers($id, $annonces)['bloquants']);

        $operation = $service->lancerTiers($this->administrateur(), $id, $catalogue);
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton']);

        self::assertSame('terminee', $reponse['statut'], (string) $reponse['erreur']);
        self::assertSame('1.1.0', json_decode((string) file_get_contents($this->site.'/extensions/'.$id.'/module.json'), true)['version']);
        self::assertFileDoesNotExist($this->site.'/extensions/'.$id.'/Aide/1.0.0.txt', 'module remplacé en entier');
        self::assertFileExists($this->site.'/extensions/tiers/module.json', 'les autres modules d\'autres auteurs ne bougent pas');
        self::assertSame('1.1.0', $this->pdo->query("SELECT tiers_accepte_version FROM modules WHERE id = '{$id}'")->fetchColumn(), 'nouvelle version acceptée : le module reste chargé');
        self::assertSame('<?php // ancien', file_get_contents($this->site.'/public/index.php'), 'portail pas touché');

        // Et le retour à la version précédente remet aussi l'acceptation d'avant.
        $retour = $service->lancerRetour($this->administrateur(), $operation['uuid'], new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        self::assertSame('terminee', $this->conduire($service, $retour['uuid'], $retour['jeton'])['statut']);
        self::assertSame('1.0.0', json_decode((string) file_get_contents($this->site.'/extensions/'.$id.'/module.json'), true)['version']);
        self::assertSame('1.0.0', $this->pdo->query("SELECT tiers_accepte_version FROM modules WHERE id = '{$id}'")->fetchColumn());
    }

    public function testModuleDUnAutreAuteurRefuseSansLaBonneCle(): void
    {
        $auteur = $this->auteurApprouve();
        $id = 'tiers'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8);
        $this->ecrireTiers($this->site.'/extensions/'.$id, $id, '1.0.0', $auteur['cle_publique']);
        $service = $this->service($this->registreTiers($id, '1.0.0'));
        // Archive signée par une autre clé que celle de l'auteur : refusée avant toute écriture.
        $intrus = SignatureCatalogue::generer(self::PHRASE);
        $catalogue = $this->catalogueDe([$id => $this->entreeCatalogue($this->archiveTiers($id, '1.1.0', $intrus, $auteur), '1.1.0')]);
        $operation = $service->lancerTiers($this->administrateur(), $id, $catalogue);
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton']);

        self::assertSame('echec', $reponse['statut']);
        self::assertStringContainsString('auteur de confiance', (string) $reponse['erreur']);
        self::assertSame('1.0.0', json_decode((string) file_get_contents($this->site.'/extensions/'.$id.'/module.json'), true)['version']);

        // Une version qui demande un portail plus récent n'est pas proposée seule.
        $annonces = MisesAJour::annonces($this->catalogueDe([$id => ['noyau' => '>=99'] + $this->entreeCatalogue($this->archiveTiers($id, '1.2.0', $auteur), '1.2.0')])->composants);
        self::assertSame('tiers_exige_portail', $service->planTiers($id, $annonces)['bloquants'][0]['cle'] ?? null);
    }

    public function testAjouterUnModuleOfficielParTeleversement(): void
    {
        $nom = 'Televerse'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8);
        $id = strtolower($nom);
        $service = $this->service();
        $this->archiveModule($nom, '1.0.0', '>=1.19 <2');
        $archive = $this->dossier.'/blobora-'.$id.'-1.0.0.zip';
        $jeton = $service->deposerTeleversement($this->administrateur(), $archive, (int) filesize($archive));
        $analyse = $service->analyserTeleversement($this->administrateur(), $jeton);
        self::assertSame([$id, '1.0.0', false, null], [$analyse['id'], $analyse['version'], $analyse['tiers'], $analyse['avant']]);
        self::assertFalse(MisesAJour::bloque($service->controlesTeleversement($analyse)));

        $operation = $service->lancerTeleversement($this->administrateur(), $jeton);
        $reponse = $this->conduire($service, $operation['uuid'], $operation['jeton']);

        self::assertSame('terminee', $reponse['statut'], (string) $reponse['erreur']);
        self::assertSame('valide', SignatureModule::verifier($this->site.'/src/Modules/'.$nom, $id, '1.0.0')['etat']);
        self::assertSame('televersement', $this->pdo->query("SELECT type FROM mises_a_jour WHERE uuid = '{$operation['uuid']}'")->fetchColumn());
        self::assertFileDoesNotExist($this->site.'/var/mises-a-jour/televersements/'.$jeton.'.zip', 'archive rangée dans l\'opération');
        self::assertSame('', is_file($this->dossier.'/http.jsonl') ? trim((string) file_get_contents($this->dossier.'/http.jsonl')) : '', 'aucun téléchargement');
    }

    public function testAjouterUnModuleDUnAutreAuteurParTeleversement(): void
    {
        $auteur = $this->auteurApprouve();
        $id = 'tiers'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8);
        $service = $this->service();
        $archive = $this->archiveTiers($id, '0.1.0', $auteur);
        $jeton = $service->deposerTeleversement($this->administrateur(), $archive, (int) filesize($archive));
        $analyse = $service->analyserTeleversement($this->administrateur(), $jeton);
        self::assertTrue($analyse['tiers']);
        self::assertSame('La Rustine', $analyse['auteur']);
        self::assertSame(SignatureCatalogue::empreinte($auteur['cle_publique']), $analyse['empreinte']);

        $operation = $service->lancerTeleversement($this->administrateur(), $jeton);
        self::assertSame('terminee', $this->conduire($service, $operation['uuid'], $operation['jeton'])['statut']);
        self::assertFileExists($this->site.'/extensions/'.$id.'/src/Module.php');
        self::assertFalse($this->pdo->query("SELECT tiers_accepte_version FROM modules WHERE id = '{$id}'")->fetchColumn(), 'un nouveau module d\'un autre auteur s\'accepte ensuite');
    }

    public function testTeleversementsRefuses(): void
    {
        $service = $this->service();
        $admin = $this->administrateur();
        $refus = function (string $archive) use ($service, $admin): OperationRefusee {
            try {
                $service->analyserTeleversement($admin, $service->deposerTeleversement($admin, $archive, (int) filesize($archive)));
            } catch (OperationRefusee $e) {
                return $e;
            }
            self::fail('archive acceptée : '.$archive);
        };

        // Non signée.
        $source = $this->dossier.'/nonsigne/nonsigne';
        $this->ecrireTiers($source, 'nonsigne', '1.0.0', 'x');
        PublicationArchives::compresser($source, $this->dossier.'/nonsigne.zip');
        self::assertSame('core.mises_a_jour.ajouter.erreurs.non_signee', $refus($this->dossier.'/nonsigne.zip')->cleMessage);
        // Clé inconnue : l'empreinte est donnée, pour pouvoir approuver l'auteur.
        $inconnue = SignatureCatalogue::generer(self::PHRASE);
        $e = $refus($this->archiveTiers('inconnu', '1.0.0', $inconnue));
        self::assertSame('core.mises_a_jour.ajouter.erreurs.cle_inconnue', $e->cleMessage);
        self::assertSame(SignatureCatalogue::empreinte($inconnue['cle_publique']), $e->parametres['empreinte']);
        // Module officiel signé par une autre clé que celle du projet.
        $nom = 'Faux'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 6);
        $source = $this->dossier.'/faux/'.$nom;
        $this->ecrireModule($source, $nom, '1.0.0', '>=1.19 <2');
        file_put_contents($source.'/'.SignatureModule::FICHIER, SignatureModule::signer($source, strtolower($nom), '1.0.0', $inconnue['fichier'], self::PHRASE));
        PublicationArchives::compresser($source, $this->dossier.'/faux.zip');
        $e = $refus($this->dossier.'/faux.zip');
        self::assertSame('core.mises_a_jour.ajouter.erreurs.pas_projet', $e->cleMessage);
        self::assertSame(SignatureCatalogue::empreinte($inconnue['cle_publique']), $e->parametres['empreinte']);
        // Identifiant réservé dans une archive d'un autre auteur.
        $auteur = $this->auteurApprouve();
        self::assertSame('core.mises_a_jour.ajouter.erreurs.reserve', $refus($this->archiveTiers('stock', '9.0.0', $auteur))->cleMessage);
        // Pas une archive.
        file_put_contents($this->dossier.'/texte.zip', 'ceci n\'est pas un zip');
        try {
            $service->deposerTeleversement($admin, $this->dossier.'/texte.zip', (int) filesize($this->dossier.'/texte.zip'));
            self::fail('fichier texte accepté');
        } catch (OperationRefusee $e) {
            self::assertSame('core.mises_a_jour.ajouter.erreurs.type', $e->cleMessage);
        }
        // Version pas plus récente que celle installée.
        $this->ecrireTiers($this->site.'/extensions/deja', 'deja', '2.0.0', $auteur['cle_publique']);
        $service = $this->service($this->registreTiers('deja', '2.0.0'));
        $archive = $this->archiveTiers('deja', '1.5.0', $auteur);
        try {
            $service->analyserTeleversement($admin, $service->deposerTeleversement($admin, $archive, (int) filesize($archive)));
            self::fail('version plus ancienne acceptée');
        } catch (OperationRefusee $e) {
            self::assertSame('core.mises_a_jour.ajouter.erreurs.pas_plus_recente', $e->cleMessage);
        }
        // L'archive d'un autre administrateur n'est pas accessible.
        $jeton = $service->deposerTeleversement($admin, $archive, (int) filesize($archive));
        $autre = (new UtilisateurDepot(new Connexion(BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse())))->parId($this->creerCompte('autre-admin', Role::Admin));
        $this->expectException(OperationRefusee::class);
        $service->analyserTeleversement($autre ?? $admin, $jeton);
    }
}
