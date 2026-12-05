<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Noyau;

use Blobora\Core\Infrastructure\Catalogue\PublicationArchives;
use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Catalogue\SignatureModule;
use Blobora\Core\Infrastructure\Persistence\AuteursConfianceDepot;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Install\FichierConfiguration;
use Blobora\Core\Kernel\Config;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Core\MiseAJour\Secours;
use Blobora\Core\Service\GestionModules;
use Blobora\Tests\Support\BaseDeTest;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/**
 * Phase 64 — modules réservés à certains environnements (ADR 0045), effet de publication du catalogue
 * (ADR 0047), revue Blobora des modules d'autres auteurs (ADR 0046) et versions retirées
 * (docs/specifications/catalogue-blobora.md §3, §5, §6).
 */
final class EnvironnementsEtRevueTest extends PortailInstalle
{
    private const PHRASE = 'phrase secrète des tests de la revue';

    private ?ModuleAbstrait $outil = null;

    /**
     * Module officiel réservé hors production, déclarant l'effet de publication du catalogue.
     * Installé et activé avec le portail de production : c'est le cas d'une base de recette
     * restaurée sur la production.
     */
    private function outil(): ModuleAbstrait
    {
        if (null === $this->outil) {
            $dossier = sys_get_temp_dir().'/portail-outil-'.bin2hex(random_bytes(4));
            mkdir($dossier, 0o777, true);
            file_put_contents($dossier.'/module.json', (string) json_encode([
                'id' => 'outil', 'version' => '1.0.0', 'nom' => 'Outil du mainteneur', 'description' => 'Essai.', 'icone' => 'icone.svg',
                'auteur' => ['nom' => 'Eric Fourchon'], 'licence' => 'AGPL-3.0-or-later', 'noyau' => '>=1.26 <2', 'contrat' => 1,
                'environnements' => ['preproduction', 'recette', 'qualification', 'developpement'], 'distribue' => false,
                'effets' => ['publication_catalogue'],
            ]));
            $this->outil = new class($dossier) extends ModuleAbstrait {
                public function __construct(private readonly string $racine)
                {
                }

                protected function dossierRacine(): string
                {
                    return $this->racine;
                }

                public function routes(RouteCollection $routes): void
                {
                    $routes->get('/outil', static fn (Request $r): Response => Response::texte('outil chargé'), ['nom' => 'outil.accueil', 'public' => true]);
                }
            };
        }

        return $this->outil;
    }

    protected function modulesInstalles(): array
    {
        return [$this->outil()];
    }

    protected function tearDown(): void
    {
        if (null !== $this->outil) {
            exec('rm -rf '.escapeshellarg((string) $this->outil->manifeste()?->dossier));
        }
        parent::tearDown();
    }

    /** @param array<string, string> $env */
    private function admin(array $env = []): Navigateur
    {
        $admin = new Navigateur($this->racine->chemin, $this->modulesInstalles(), '192.0.2.64', $env);
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);

        return $admin;
    }

    /** @param array<string, mixed> $ajout */
    private function configurer(array $ajout): void
    {
        $fichier = $this->racine->chemin.'/var/'.Config::FICHIER;
        $config = require $fichier;
        FichierConfiguration::ecrire($fichier, array_replace_recursive($config, $ajout), 'le test');
    }

    /** @return list<string> */
    private function modulesActifsEnBase(): array
    {
        $valeur = json_decode((string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'modules.actifs'")->fetchColumn(), true);

        return \is_array($valeur) ? $valeur : [];
    }

    public function testModuleReserveIndisponibleEnProductionEtConserveActif(): void
    {
        self::assertSame(['outil'], $this->modulesActifsEnBase(), 'activé par l\'installateur, qui ne filtre pas');
        $admin = $this->admin();
        self::assertSame(404, $admin->get('/outil')->statut(), 'aucune route du module réservé en production');

        $modules = $admin->get('/admin/parametres/modules')->corps();
        self::assertStringContainsString('Indisponible', $modules);
        self::assertStringContainsString('réservé aux environnements Pré-production, Recette, Qualification, Développement ; ce portail est en Production', $modules);
        $details = $admin->get('/admin/parametres/modules/outil/details')->corps();
        self::assertStringContainsString('Environnements', $details);
        self::assertStringContainsString('Pré-production, Recette, Qualification, Développement', $details);

        $maintenance = $admin->get('/admin/maintenance')->corps();
        self::assertStringContainsString('marqués actifs mais ne sont pas chargés', $maintenance);
        self::assertStringContainsString('<code>outil</code>', $maintenance);
        self::assertStringNotContainsString('Publication du catalogue : réelle', $maintenance, 'aucun bandeau en production');

        $admin->get('/admin/parametres/modules');
        self::assertSame(303, $admin->post('/admin/parametres/modules/outil/activer', [], true, '/admin/parametres/modules')->statut());
        self::assertSame(404, $admin->get('/outil')->statut(), 'activation refusée');

        // Enregistrer d'autres modules ne retire pas le module réservé de la liste demandée.
        $kernel = $admin->kernel();
        $kernel->demarrer();
        $kernel->conteneur()->get(GestionModules::class)->definirActifs([], null);
        self::assertSame(['outil'], $this->modulesActifsEnBase(), 'reste marqué actif : il reviendra seul dans un environnement prévu');
    }

    public function testModuleReserveChargeHorsProductionAvecLeBandeauDePublication(): void
    {
        $recette = $this->admin(['PORTAIL_ENVIRONNEMENT' => 'recette']);
        $reponse = $recette->get('/outil');
        self::assertSame(200, $reponse->statut());
        self::assertSame('outil chargé', $reponse->corps());
        $accueil = $recette->get('/')->corps();
        self::assertStringContainsString('Publication du catalogue : réelle', $accueil, 'rappel dans le bandeau : un module actif publie réellement');
        self::assertStringNotContainsString('marqués actifs mais ne sont pas chargés', $recette->get('/admin/maintenance')->corps());

        // Surcharge qui bloque l'effet : plus de rappel.
        $this->configurer(['environnement' => ['effets' => ['publication_catalogue' => 'bloque']]]);
        self::assertStringNotContainsString('Publication du catalogue : réelle', $this->admin(['PORTAIL_ENVIRONNEMENT' => 'recette'])->get('/')->corps());
    }

    /**
     * Archive d'un module d'un autre auteur, signée par l'auteur, éventuellement revue.
     *
     * @param array{cle_publique: string, fichier: string} $auteur
     * @param array{cle_publique: string, fichier: string}|null $revue
     * @param array<string, mixed> $champs
     */
    private function archive(string $dossier, string $id, array $auteur, ?array $revue, array $champs = []): string
    {
        $source = $dossier.'/construction/'.$id;
        foreach ([
            'module.json' => json_encode($champs + ['id' => $id, 'version' => '0.1.0', 'nom' => 'Relais', 'description' => 'Module d\'essai d\'un autre auteur.', 'icone' => 'icone.svg',
                'auteur' => ['nom' => 'La Rustine'], 'licence' => 'AGPL-3.0-or-later', 'noyau' => '>=1.0 <99', 'contrat' => 1, 'espace_de_noms' => 'Rustine\\Relais\\',
                'cle_publique' => $auteur['cle_publique']]),
            'src/Module.php' => '<?php namespace Rustine\Relais; final class Module extends \Blobora\Core\Kernel\Module\ModuleAbstrait {}',
            'icone.svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><circle cx="24" cy="24" r="20"/></svg>',
        ] as $chemin => $contenu) {
            @mkdir(\dirname($source.'/'.$chemin), 0o777, true);
            file_put_contents($source.'/'.$chemin, (string) $contenu);
        }
        file_put_contents($source.'/'.SignatureModule::FICHIER, SignatureModule::signer($source, $id, '0.1.0', $auteur['fichier'], self::PHRASE));
        if (null !== $revue) {
            file_put_contents($source.'/'.SignatureModule::FICHIER, SignatureModule::contresigner($source, $id, '0.1.0', $revue['fichier'], self::PHRASE, '2026-12-10'));
        }
        PublicationArchives::compresser($source, $dossier.'/'.$id.'.zip');

        return $dossier.'/'.$id.'.zip';
    }

    public function testArchiveRevueParBloboraInstallableSansApprouverLAuteur(): void
    {
        $auteur = SignatureCatalogue::generer(self::PHRASE);
        $revue = SignatureCatalogue::generer(self::PHRASE);
        $dossier = $this->racine->chemin.'/essai-revue';
        mkdir($dossier, 0o777, true);
        $archive = $this->archive($dossier, 'relais', $auteur, $revue);

        // Sans clé de revue connue du noyau : clé d'auteur inconnue, archive refusée.
        $admin = $this->admin();
        $admin->get('/admin/parametres/modules/ajouter');
        $refus = $admin->televerser('/admin/parametres/modules/ajouter', [], ['archive' => $archive], '/admin/parametres/modules/ajouter');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('clé que vous n&#039;avez pas approuvée', $refus->corps());

        $this->configurer(['modules' => ['cle_revue' => $revue['cle_publique']]]);
        $admin = $this->admin();
        $admin->get('/admin/parametres/modules/ajouter');
        $analyse = $admin->televerser('/admin/parametres/modules/ajouter', [], ['archive' => $archive], '/admin/parametres/modules/ajouter');
        self::assertSame(200, $analyse->statut());
        self::assertStringContainsString('Module de La Rustine, vérifié par Blobora (revu le 10/12/2026)', $analyse->corps());
        self::assertStringContainsString('name="comprends"', $analyse->corps(), 'l\'acceptation reste demandée');
        self::assertSame(1, preg_match('/name="archive" value="([0-9a-f]{32})"/', $analyse->corps(), $m));
        $lance = $admin->post('/admin/parametres/modules/ajouter/confirmer', ['archive' => $m[1], 'comprends' => '1', 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/parametres/modules/ajouter');
        self::assertSame(303, $lance->statut());
        $operation = Secours::lireJson($this->racine->chemin.'/var/mises-a-jour/en-cours.json')['uuid'] ?? '';
        $etat = Secours::lireJson($this->racine->chemin.'/var/mises-a-jour/'.$operation.'/etat.json') ?? [];
        self::assertTrue($etat['plan']['relais']['revue'] ?? false, 'auteur non approuvé : la revue sera revérifiée à la préparation');
        Secours::liberer($this->racine->chemin);

        // Revue désactivée par la configuration : refusée de nouveau.
        $this->configurer(['modules' => ['revue_blobora' => false]]);
        $admin = $this->admin();
        $admin->get('/admin/parametres/modules/ajouter');
        self::assertSame(422, $admin->televerser('/admin/parametres/modules/ajouter', [], ['archive' => $archive], '/admin/parametres/modules/ajouter')->statut());
    }

    public function testModuleReserveNonInstallableEnProduction(): void
    {
        $auteur = SignatureCatalogue::generer(self::PHRASE);
        $dossier = $this->racine->chemin.'/essai-reserve';
        mkdir($dossier, 0o777, true);
        $this->configurer(['modules' => ['cle_revue' => SignatureCatalogue::generer(self::PHRASE)['cle_publique']]]);
        $connexion = new Connexion(BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse());
        $eric = (new UtilisateurDepot($connexion))->parId($this->idDe(self::ADMIN));
        self::assertNotNull($eric);
        (new AuteursConfianceDepot($connexion, new JournalWriter($connexion)))->ajouter('La Rustine', $auteur['cle_publique'], $eric);
        $archive = $this->archive($dossier, 'relais', $auteur, null, ['environnements' => ['developpement']]);

        $admin = $this->admin();
        $admin->get('/admin/parametres/modules/ajouter');
        $refus = $admin->televerser('/admin/parametres/modules/ajouter', [], ['archive' => $archive], '/admin/parametres/modules/ajouter');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('réservé aux environnements Développement ; ce portail est en Production', $refus->corps());

        $dev = $this->admin(['PORTAIL_ENVIRONNEMENT' => 'developpement']);
        $dev->get('/admin/parametres/modules/ajouter');
        self::assertSame(200, $dev->televerser('/admin/parametres/modules/ajouter', [], ['archive' => $archive], '/admin/parametres/modules/ajouter')->statut());
    }

    public function testVersionRetireeSignaleeSurLaCarteDansMaintenanceEtEnAFaire(): void
    {
        // La version installée du noyau est celle qu'on retire (suit Kernel::VERSION).
        $noyau = \Blobora\Core\Kernel\Kernel::VERSION;
        $this->pdo->exec("INSERT INTO catalogue_versions (composant, source, version, nouveautes, officiel, retirees, verifie_le)
            VALUES ('core', 'officiel', '{$noyau}', '', 1, '[{\"version\": \"{$noyau}\", \"motif\": \"Faille de sécurité\"}]', NOW()),
                   ('outil', 'officiel', '1.0.0', '', 1, '[{\"version\": \"1.0.0\", \"motif\": \"\"}]', NOW())");
        $admin = $this->admin();
        $maintenance = $admin->get('/admin/maintenance')->corps();
        self::assertStringContainsString('id="versions-retirees"', $maintenance);
        self::assertStringContainsString('core '.$noyau.' : Faille de sécurité', $maintenance);
        self::assertStringContainsString('outil 1.0.0 : aucun motif indiqué', $maintenance);
        self::assertStringContainsString('Version retirée par le projet : core '.$noyau.', outil 1.0.0', $admin->get('/')->corps());
        self::assertStringContainsString('Version retirée', $admin->get('/admin/parametres/modules')->corps());
    }
}
