<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Kernel;

use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Domain\Environnement\ModeEffet;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\Extensions;
use Blobora\Core\Kernel\Module\LecteurManifeste;
use Blobora\Core\Kernel\Module\Manifeste;
use Blobora\Core\Kernel\Module\ManifesteInvalide;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Phase 64 — modules réservés à certains environnements (docs/specifications/catalogue-blobora.md §3, ADR 0045),
 * champ `distribue` et effet `publication_catalogue` (ADR 0047).
 */
final class EnvironnementsModulesTest extends TestCase
{
    private const HORS_PRODUCTION = ['preproduction', 'recette', 'qualification', 'developpement'];

    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/portail-environnements-'.bin2hex(random_bytes(4));
        mkdir($this->dossier, 0o777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dossier));
    }

    /** @param array<string, mixed> $champs */
    private static function manifeste(string $id, array $champs = []): string
    {
        return (string) json_encode($champs + [
            'id' => $id, 'version' => '1.0.0', 'nom' => ucfirst($id), 'description' => 'Essai.', 'icone' => 'icone.svg',
            'auteur' => ['nom' => 'Essai'], 'licence' => 'MIT', 'noyau' => '>=1.0 <2', 'contrat' => 1,
        ]);
    }

    /** @param array<string, mixed> $champs */
    private function module(string $id, array $champs = []): ModuleAbstrait
    {
        $dossier = $this->dossier.'/'.$id;
        mkdir($dossier);
        file_put_contents($dossier.'/module.json', self::manifeste($id, $champs));

        return new class($dossier) extends ModuleAbstrait {
            public function __construct(private readonly string $racine)
            {
            }

            protected function dossierRacine(): string
            {
                return $this->racine;
            }

            public function routes(RouteCollection $routes): void
            {
                $routes->get('/'.$this->id(), static fn () => null, ['nom' => $this->id().'.accueil']);
            }
        };
    }

    public function testChampEnvironnementsDuManifeste(): void
    {
        $tous = LecteurManifeste::lire(self::manifeste('essai'), 'essai');
        self::assertNull($tous->environnements, 'absent : tous les environnements');
        self::assertTrue($tous->fonctionneEn(EnvironnementPortail::Production));
        self::assertTrue($tous->distribue);
        self::assertNull($tous->cleRevue);

        $reserve = LecteurManifeste::lire(self::manifeste('essai', ['environnements' => self::HORS_PRODUCTION, 'distribue' => false]), 'essai');
        self::assertSame([EnvironnementPortail::Preproduction, EnvironnementPortail::Recette, EnvironnementPortail::Qualification, EnvironnementPortail::Developpement], $reserve->environnements);
        self::assertFalse($reserve->fonctionneEn(EnvironnementPortail::Production));
        self::assertTrue($reserve->fonctionneEn(EnvironnementPortail::Recette));
        self::assertFalse($reserve->distribue);

        foreach ([
            [[], 'liste non vide attendue'],
            [['recette', 'développement'], '« développement » inconnu'],
            [['test'], '« test » inconnu'],
            ['recette', 'environnements : liste attendue'],
        ] as [$valeur, $message]) {
            try {
                LecteurManifeste::lire(self::manifeste('essai', ['environnements' => $valeur]), 'essai');
                self::fail('environnements invalides acceptés : '.json_encode($valeur));
            } catch (ManifesteInvalide $e) {
                self::assertStringContainsString($message, implode(' ; ', $e->erreurs));
            }
        }
        try {
            LecteurManifeste::lire(self::manifeste('essai', ['distribue' => 'non', 'cle_revue' => 'courte']), 'essai');
            self::fail('distribue et cle_revue invalides acceptés');
        } catch (ManifesteInvalide $e) {
            self::assertStringContainsString('distribue : true ou false', implode(' ; ', $e->erreurs));
            self::assertStringContainsString('cle_revue', implode(' ; ', $e->erreurs));
        }
        self::assertContains('catalogue_blobora', Manifeste::IDENTIFIANTS_RESERVES);
        self::assertContains('cloud', Manifeste::IDENTIFIANTS_RESERVES);
    }

    public function testChampComposantsDuManifeste(): void
    {
        $manifeste = LecteurManifeste::lire(self::manifeste('essai', ['composants' => [
            ['nom' => 'OpenSSH', 'licence' => 'BSD', 'url' => 'https://www.openssh.com', 'usage' => 'Dépôt'],
        ]]), 'essai');
        self::assertSame([['nom' => 'OpenSSH', 'licence' => 'BSD', 'url' => 'https://www.openssh.com', 'usage' => 'Dépôt', 'version' => null]], $manifeste->composants);
        self::assertSame([], LecteurManifeste::lire(self::manifeste('essai'), 'essai')->composants);
        try {
            LecteurManifeste::lire(self::manifeste('essai', ['composants' => [['nom' => 'X', 'licence' => 'MIT', 'url' => 'http://x.org', 'usage' => 'y']]]), 'essai');
            self::fail('adresse non HTTPS acceptée');
        } catch (ManifesteInvalide $e) {
            self::assertStringContainsString('composants[0]', implode(' ; ', $e->erreurs));
        }
    }

    public function testModuleReserveJamaisActiveEnProduction(): void
    {
        $outil = $this->module('outil', ['environnements' => self::HORS_PRODUCTION]);
        $libre = $this->module('libre');
        $dependant = $this->module('dependant', ['dependances' => ['outil' => '>=1.0']]);

        $registre = new ModuleRegistry([$outil, $libre, $dependant]);
        $registre->definirEnvironnement(EnvironnementPortail::Production);
        $refuses = $registre->activer(['outil', 'libre', 'dependant'], '1.26.0');

        self::assertSame(['libre'], $registre->idsActifs());
        self::assertSame('réservé aux environnements Pré-production, Recette, Qualification, Développement ; ce portail est en Production', $refuses['outil']);
        self::assertStringContainsString('dépend du module outil, réservé aux environnements', $refuses['dependant']);
        self::assertSame(['outil' => $refuses['outil']], $registre->horsEnvironnement(), 'seul le module réservé est « hors environnement »');
        $routes = new RouteCollection();
        $registre->enregistrerRoutes($routes);
        self::assertFalse($routes->aNom('outil.accueil'), 'rien du module réservé n\'est enregistré');
        self::assertTrue($routes->aNom('libre.accueil'));
        self::assertNotNull($registre->raisonEnvironnement($registre->manifesteDe('outil')), 'carte Indisponible même s\'il n\'est pas demandé');
    }

    public function testModuleReserveActiveDansUnEnvironnementPrevu(): void
    {
        $registre = new ModuleRegistry([$this->module('outil', ['environnements' => self::HORS_PRODUCTION]), $this->module('dependant', ['dependances' => ['outil' => '>=1.0']])]);
        $registre->definirEnvironnement(EnvironnementPortail::Recette);

        self::assertSame([], $registre->activer(['outil', 'dependant'], '1.26.0'));
        self::assertSame(['outil', 'dependant'], $registre->idsActifs());
        self::assertSame([], $registre->horsEnvironnement());

        // Sans environnement connu (installateur, tests unitaires) : rien n'est écarté pour son environnement.
        $sans = new ModuleRegistry([$this->module('autre', ['environnements' => ['developpement']])]);
        self::assertSame([], $sans->activer(['autre'], '1.26.0'));
    }

    public function testModuleDUnAutreAuteurReserveJamaisCharge(): void
    {
        mkdir($this->dossier.'/extensions/outil/src', 0o777, true);
        file_put_contents($this->dossier.'/extensions/outil/module.json', self::manifeste('outil', ['espace_de_noms' => 'Essai\\Outil\\', 'environnements' => ['developpement']]));
        // Le code n'est jamais inclus : un fichier qui échouerait au chargement le prouve.
        file_put_contents($this->dossier.'/extensions/outil/src/Module.php', '<?php throw new \RuntimeException("chargé à tort");');
        mkdir($this->dossier.'/extensions/nondistribue/src', 0o777, true);
        file_put_contents($this->dossier.'/extensions/nondistribue/module.json', self::manifeste('nondistribue', ['espace_de_noms' => 'Essai\\Nd\\', 'distribue' => false]));
        file_put_contents($this->dossier.'/extensions/nondistribue/src/Module.php', '<?php');

        $extensions = new Extensions($this->dossier.'/extensions');
        self::assertStringContainsString('distribue : réservé aux modules officiels', implode(' ', $extensions->erreurs()['nondistribue']));

        $registre = new ModuleRegistry();
        $registre->definirEnvironnement(EnvironnementPortail::Production);
        $registre->ajouterExtensions($extensions, ['outil' => '1.0.0'], true);
        self::assertSame([], $registre->disponibles(), 'accepté, mais réservé au développement : jamais chargé');
        self::assertStringContainsString('ce portail est en Production', (string) $registre->tiersNonCharges()['outil']['raison']);
        $refuses = $registre->activer(['outil'], '1.26.0');
        self::assertArrayHasKey('outil', $registre->horsEnvironnement(), 'demandé actif : signalé dans Maintenance, pas « introuvable »');
        self::assertStringContainsString('réservé aux environnements Développement', $refuses['outil']);
    }

    public function testPolitiqueDeLaPublicationDuCatalogue(): void
    {
        self::assertSame(ModeEffet::Bloque, EnvironnementPortail::Production->politique()->modeParDefaut(Effet::PublicationCatalogue));
        foreach ([EnvironnementPortail::Preproduction, EnvironnementPortail::Recette, EnvironnementPortail::Qualification, EnvironnementPortail::Developpement] as $environnement) {
            self::assertSame(ModeEffet::Reel, $environnement->politique()->modeParDefaut(Effet::PublicationCatalogue), $environnement->value);
            // Les autres protections ne sont pas relâchées.
            self::assertNotSame(ModeEffet::Reel, $environnement->politique()->modeParDefaut(Effet::ServiceExterne), $environnement->value);
        }
        foreach ([Effet::Courriel, Effet::ServiceExterne, Effet::DocumentOfficiel, Effet::IndexationPublique] as $effet) {
            self::assertSame(ModeEffet::Reel, EnvironnementPortail::Production->politique()->modeParDefaut($effet), 'production inchangée : '.$effet->value);
        }
        LecteurManifeste::lire(self::manifeste('essai', ['effets' => ['publication_catalogue']]), 'essai');
    }
}
