<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel;

use Blobora\Core\Domain\Adhesion\AdhesionsInterface;
use Blobora\Core\Domain\Adhesion\AucuneAdhesion;
use Blobora\Core\Domain\Aide\AucuneAide;
use Blobora\Core\Domain\Aide\FournisseurAideInterface;
use Blobora\Core\Domain\Aide\SourcesAide;
use Blobora\Core\Domain\Enfant\AucunHebergementEnfants;
use Blobora\Core\Domain\Enfant\AucunImportEnfants;
use Blobora\Core\Domain\Enfant\AucunReferentielEnfants;
use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Enfant\HebergementEnfantsInterface;
use Blobora\Core\Domain\Enfant\ImportEnfantsInterface;
use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Environnement\Politique;
use Blobora\Core\Domain\Paiement\AucunEncaissement;
use Blobora\Core\Domain\Paiement\EncaissementsInterface;
use Blobora\Core\Domain\Securite\PermissionsNoyau;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Http\ContexteSession;
use Blobora\Core\Http\Controller\AccueilController;
use Blobora\Core\Http\Controller\AdministrationController;
use Blobora\Core\Http\Controller\ApplicationsController;
use Blobora\Core\Http\Controller\AProposController;
use Blobora\Core\Http\Controller\ChampsController;
use Blobora\Core\Http\Controller\ConnexionController;
use Blobora\Core\Http\Controller\ConsultationPubliqueController;
use Blobora\Core\Http\Controller\CorbeilleController;
use Blobora\Core\Http\Controller\CronController;
use Blobora\Core\Http\Controller\DemoController;
use Blobora\Core\Http\Controller\GroupesController;
use Blobora\Core\Http\Controller\IdentiteController;
use Blobora\Core\Http\Controller\InstallationController;
use Blobora\Core\Http\Controller\JournalController;
use Blobora\Core\Http\Controller\ListesController;
use Blobora\Core\Http\Controller\MaintenanceController;
use Blobora\Core\Http\Controller\MediaController;
use Blobora\Core\Http\Controller\MiseAJourController;
use Blobora\Core\Http\Controller\MisesAJourController;
use Blobora\Core\Http\Controller\ModulesController;
use Blobora\Core\Http\Controller\MotDePasseController;
use Blobora\Core\Http\Controller\MotDePasseOublieController;
use Blobora\Core\Http\Controller\ParametresController;
use Blobora\Core\Http\Controller\PwaController;
use Blobora\Core\Http\Controller\RechercheController;
use Blobora\Core\Http\Controller\RobotsController;
use Blobora\Core\Http\Controller\SanteController;
use Blobora\Core\Http\Controller\TiersController;
use Blobora\Core\Http\Controller\UtilisateursController;
use Blobora\Core\Http\Controller\VuesController;
use Blobora\Core\Http\Middleware\ConsultationPubliqueMiddleware;
use Blobora\Core\Http\Middleware\ContexteAnonymeMiddleware;
use Blobora\Core\Http\Middleware\CsrfMiddleware;
use Blobora\Core\Http\Middleware\SessionMiddleware;
use Blobora\Core\Infrastructure\Courriel\TransportEnregistre;
use Blobora\Core\Infrastructure\Courriel\TransportInterface;
use Blobora\Core\Infrastructure\Courriel\TransportPhpMailer;
use Blobora\Core\Infrastructure\Document\PdfRenderer;
use Blobora\Core\Infrastructure\Document\PortableMarkdownRenderer;
use Blobora\Core\Infrastructure\Http\ClientHttp;
use Blobora\Core\Infrastructure\Http\ClientHttpEnregistre;
use Blobora\Core\Infrastructure\Http\ClientHttpInterface;
use Blobora\Core\Infrastructure\Logger\FichierLogger;
use Blobora\Core\Infrastructure\Persistence\AuteursConfianceDepot;
use Blobora\Core\Infrastructure\Persistence\CatalogueDepot;
use Blobora\Core\Infrastructure\Persistence\ChampDepot;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\EtatModulesDepot;
use Blobora\Core\Infrastructure\Persistence\JetonReinitialisationDepot;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Infrastructure\Persistence\Migrateur;
use Blobora\Core\Infrastructure\Persistence\MisesAJourDepot;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Persistence\ReferencesListesNoyau;
use Blobora\Core\Infrastructure\Persistence\TentativeDepot;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\MaintenanceMiddleware;
use Blobora\Core\Kernel\Http\Pipeline;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Http\Route;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Http\SecurityHeadersMiddleware;
use Blobora\Core\Kernel\Module\Extensions;
use Blobora\Core\Kernel\Module\LecteurManifeste;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\Service\ConfianceModules;
use Blobora\Core\Service\ConservationDonnees;
use Blobora\Core\Service\Courriels;
use Blobora\Core\Service\EvenementsDiffuses;
use Blobora\Core\Service\FichierService;
use Blobora\Core\Service\GestionChamps;
use Blobora\Core\Service\GestionCorbeille;
use Blobora\Core\Service\GestionDemo;
use Blobora\Core\Service\GestionEnvironnement;
use Blobora\Core\Service\GestionListes;
use Blobora\Core\Service\GestionTiers;
use Blobora\Core\Service\GestionVues;
use Blobora\Core\Service\IconesModules;
use Blobora\Core\Service\Identite\Emetteur;
use Blobora\Core\Service\Maintenance\ControleCatalogue;
use Blobora\Core\Service\Maintenance\ControleFichiersAbsents;
use Blobora\Core\Service\Maintenance\ControleReferencesFichiers;
use Blobora\Core\Service\Maintenance\GestionMaintenance;
use Blobora\Core\Service\Maintenance\GestionOrphelins;
use Blobora\Core\Service\MiseAJour\InstallationModules;
use Blobora\Core\Service\MiseAJour\MisesAJour;
use Blobora\Core\Service\Navigation;
use Blobora\Core\Service\PhotoService;
use Blobora\Core\Service\Publications;
use Blobora\Core\Service\RevueBlobora;
use Blobora\Core\Service\ServiceDocuments;
use Blobora\Core\Service\StockageModuleService;
use Blobora\Core\Service\SuitesAnonymisation;
use Blobora\Core\Service\VerificationVersions;
use Blobora\Core\Taches\EntretienMisesAJour;
use Blobora\Core\Taches\EnvoiCourriels;
use Blobora\Core\Taches\EnvoiEvenements;
use Blobora\Core\Taches\Maintenance;
use Blobora\Core\Taches\Planificateur;
use Blobora\Core\Taches\PurgeCorbeille;
use Blobora\Core\Taches\PurgeJetons;
use Blobora\Core\Taches\PurgeSessions;
use Blobora\Core\Taches\PurgeTentatives;
use Blobora\Core\Taches\VerificationVersionsTache;
use Psr\Log\LoggerInterface;

/**
 * Cœur de l'application : assemble la configuration, le conteneur, les modules,
 * les routes et le pipeline de middlewares, puis traite une requête.
 */
final class Kernel
{
    public const VERSION = '1.50.0';

    private readonly Container $conteneur;

    private bool $demarre = false;

    /** @var array<string, string> modules demandés mais refusés : id => raison */
    private array $modulesRefuses = [];

    public function __construct(
        private readonly string $racine,
        private readonly Config $config,
        private readonly ?ModuleRegistry $registreFourni = null,
        private readonly string $idRequete = '',
    ) {
        $this->conteneur = new Container();
    }

    /** @param array<string, string>|null $env */
    public static function depuisRacine(string $racine, ?array $env = null): self
    {
        $racine = rtrim($racine, '/');

        return new self($racine, Config::charger($racine.'/var', $env), null, self::genererIdRequete());
    }

    public static function genererIdRequete(): string
    {
        return bin2hex(random_bytes(6));
    }

    public function racine(): string
    {
        return $this->racine;
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function conteneur(): Container
    {
        $this->demarrer();

        return $this->conteneur;
    }

    public function routes(): RouteCollection
    {
        return $this->conteneur()->get(RouteCollection::class);
    }

    public function modules(): ModuleRegistry
    {
        return $this->conteneur()->get(ModuleRegistry::class);
    }

    /** @return array<string, string> */
    public function modulesRefuses(): array
    {
        $this->demarrer();

        return $this->modulesRefuses;
    }

    /**
     * Construit les services, active les modules et enregistre les routes. Idempotent.
     */
    public function demarrer(): void
    {
        if ($this->demarre) {
            return;
        }
        $this->demarre = true;

        $c = $this->conteneur;
        $config = $this->config;
        $racine = $this->racine;
        $env = $config->environnement();

        date_default_timezone_set($config->chaine('app.fuseau', 'Europe/Paris'));

        $c->instance(self::class, $this);
        $c->instance(Container::class, $c);
        $c->instance(Config::class, $config);
        $c->instance(Environnement::class, $env);
        // Environnement du portail (ADR 0043) : une configuration invalide empêche le démarrage.
        $garde = GardeEnvironnement::depuisConfig($config);
        $c->instance(GardeEnvironnement::class, $garde);

        $logger = new FichierLogger(
            $racine.'/var/logs',
            $config->secrets(),
            Environnement::Production === $env ? 'info' : 'debug',
            '' === $this->idRequete ? '-' : $this->idRequete,
        );
        $c->instance(FichierLogger::class, $logger);
        $c->instance(LoggerInterface::class, $logger);

        $noyau = $this;
        $c->definir(Traducteur::class, static function (Container $c) use ($racine, $config, $noyau): Traducteur {
            $traducteur = new Traducteur(
                $racine.'/translations',
                $config->chaine('app.langue', 'fr'),
                $c->estConstruit(ModuleRegistry::class) ? $c->get(ModuleRegistry::class)->dossiersTraductions() : [],
            );
            // Vocabulaire adaptable (§17 bis) : lu au premier jeton [[…]] rencontré.
            $traducteur->definirVocabulaire(static fn (): Vocabulaire => $noyau->vocabulaire());

            return $traducteur;
        });
        $c->definir(RouteCollection::class, static fn (): RouteCollection => new RouteCollection());
        $c->definir(Connexion::class, static fn (): Connexion => Connexion::depuisConfig($config));
        // Encaisser depuis un module (vente…) : sans module de caisse, rien n'est proposé.
        $c->definir(EncaissementsInterface::class, static fn (): EncaissementsInterface => new AucunEncaissement());
        // Statut d'adhésion pour un autre module (alerte du prêt) : sans module d'adhésions, rien.
        $c->definir(AdhesionsInterface::class, static fn (): AdhesionsInterface => new AucuneAdhesion());
        // Référentiel commun des enfants (ADR 0056) : sans module qui le fournit, aucun enfant.
        $c->definir(EnfantsInterface::class, static fn (): EnfantsInterface => new AucunReferentielEnfants());
        // Reprise d'enfants dans ce référentiel (ADR 0057) : sans module qui le fournit, refusée.
        $c->definir(ImportEnfantsInterface::class, static fn (): ImportEnfantsInterface => new AucunImportEnfants());
        // Hébergement de l'enfant jour par jour (ADR 0061) : sans module qui le fournit, aucun jour connu.
        $c->definir(HebergementEnfantsInterface::class, static fn (): HebergementEnfantsInterface => new AucunHebergementEnfants());
        // Aide en ligne (ADR 0035) : sans module Aide, aucun bouton ni lien d'aide.
        $c->definir(FournisseurAideInterface::class, static fn (): FournisseurAideInterface => new AucuneAide());
        // Requêtes sortantes : jamais de réseau pendant les tests (fichier var/http-sortant.jsonl).
        $c->definir(ClientHttpInterface::class, static fn (): ClientHttpInterface => Environnement::Test === $env ? new ClientHttpEnregistre($racine.'/var/http-sortant.jsonl') : new ClientHttp());
        // Courriels (ADR 0042) : jamais d'envoi réel pendant les tests (fichier var/courriels-sortants.jsonl).
        $c->definir(TransportInterface::class, static fn (): TransportInterface => Environnement::Test === $env ? new TransportEnregistre($racine.'/var/courriels-sortants.jsonl') : new TransportPhpMailer());
        $kernel = $this;
        // Libellés des opérations du journal : chaque composant nomme les siennes.
        $c->definir(LibellesJournal::class, static fn (Container $c): LibellesJournal => new LibellesJournal($c->get(Traducteur::class), static fn (): array => $c->get(ModuleRegistry::class)->idsActifs()));
        $c->definir(IconesModules::class, static fn (Container $c): IconesModules => new IconesModules($c->get(ModuleRegistry::class), $racine));
        $c->definir(Vues::class, static function (Container $c) use ($racine, $env, $kernel): Vues {
            $cache = $racine.'/var/cache/twig';
            if (!is_dir($cache) && !@mkdir($cache, 0o750, true)) {
                $cache = null;
            }

            $vues = new Vues($racine.'/templates', Environnement::Test === $env ? null : $cache, $env, $c->get(Traducteur::class), $c->get(RouteCollection::class), self::VERSION);
            $vues->definirNavigation(static fn (?Utilisateur $u, Request $r): array => $c->get(Navigation::class)->construire($u, $r->chemin(),
                ($route = $r->attribut('_route')) instanceof Route ? $route->composant() : null));
            $vues->definirVuesEnregistrees(static fn (Utilisateur $u, string $cible): array => $c->get(GestionVues::class)->visibles($cible, $u));
            $vues->definirAutorisation(static fn (Utilisateur $u, string $permission): bool => $c->get(Policy::class)->autorise($u, $permission));
            $vues->definirPortail(static fn (): array => $kernel->portail());
            $vues->definirEnvironnement(static fn (): array => $kernel->environnementAffiche());
            $vues->definirGarde(static fn (): GardeEnvironnement => $c->get(GardeEnvironnement::class));
            $vues->definirAide(static fn (): FournisseurAideInterface => $c->get(FournisseurAideInterface::class));
            $vues->definirLibellesJournal(static fn (): LibellesJournal => $c->get(LibellesJournal::class));
            $vues->definirIcones(static fn (): IconesModules => $c->get(IconesModules::class));
            foreach ($c->get(ModuleRegistry::class)->dossiersTemplates() as $id => $dossier) {
                $vues->ajouterEspaceDeNoms($id, $dossier);
            }

            return $vues;
        });

        // Modules : découverte, activation selon la base (ou la configuration), services et routes.
        $registre = $this->registreFourni ?? ModuleRegistry::decouvrir($racine.'/src/Modules');
        // Un module réservé à d'autres environnements n'est jamais chargé (ADR 0045).
        $registre->definirEnvironnement($garde->environnement());
        // Modules d'autres auteurs (extensions/, ADR 0037) : chargés seulement une fois acceptés.
        $registre->ajouterExtensions(new Extensions($racine.'/extensions'), $this->tiersAcceptes($c), false !== $this->config->get('modules.tiers', true));
        $this->modulesRefuses = $registre->activer($this->modulesDemandes($c), self::VERSION);
        foreach ($this->modulesRefuses as $id => $raison) {
            $logger->warning('Module "{module}" non activé : {raison}', ['module' => $id, 'raison' => $raison]);
        }
        $c->instance(ModuleRegistry::class, $registre);
        $aideNoyau = \dirname(__DIR__).'/Aide'; // src/Core/Aide, à côté du code du noyau
        $c->instance(SourcesAide::class, new SourcesAide(
            ['core' => $aideNoyau] + $registre->dossiersAide(),
            ['core' => $aideNoyau] + $registre->dossiersAide(true),
        ));
        $c->definir(Migrateur::class, static fn (Container $c): Migrateur => new Migrateur(
            $c->get(Connexion::class),
            ['core' => $racine.'/migrations/core'] + $registre->dossiersMigrations(),
            $c->get(LoggerInterface::class),
        ));
        $registre->enregistrerServices($c);
        $c->definir(Policy::class, static fn (): Policy => new Policy(
            PermissionsNoyau::toutes() + $registre->permissions(),
            self::fusionnerMatrices(PermissionsNoyau::matrice(), $registre->matrice()),
        ));
        $c->definir(FichierService::class, static fn (Container $c): FichierService => new FichierService(
            $c->get(Connexion::class),
            $c->get(ParametreDepot::class),
            $c->get(LoggerInterface::class),
            $racine.'/var/uploads',
            $racine,
        ));
        $c->definir(StockageModuleService::class, static fn (): StockageModuleService => new StockageModuleService($racine));
        $c->definir(PortableMarkdownRenderer::class, static fn (): PortableMarkdownRenderer => new PortableMarkdownRenderer());
        $c->definir(PdfRenderer::class, static function () use ($racine): PdfRenderer {
            $polices = \Composer\InstalledVersions::getInstallPath('tecnickcom/tc-lib-pdf-font');

            return new PdfRenderer((\is_string($polices) ? $polices : $racine.'/vendor/tecnickcom/tc-lib-pdf-font').'/target/fonts');
        });
        $c->definir(ServiceDocuments::class, static fn (Container $c): ServiceDocuments => new ServiceDocuments($c->get(PdfRenderer::class), $c->get(PortableMarkdownRenderer::class)));
        $c->definir(GestionListes::class, static fn (Container $c): GestionListes => new GestionListes(
            $c->get(ListeDepot::class),
            $c->get(Connexion::class),
            $c->get(JournalWriter::class),
            [$c->get(ReferencesListesNoyau::class), ...$registre->referencesListes($c)],
        ));
        $c->definir(GestionChamps::class, static fn (Container $c): GestionChamps => new GestionChamps(
            $c->get(ChampDepot::class),
            $c->get(Connexion::class),
            $c->get(JournalWriter::class),
            $registre->ciblesChamps($c),
        ));
        $c->definir(SuitesAnonymisation::class, static fn (Container $c): SuitesAnonymisation => new SuitesAnonymisation($registre->anonymisationComptes($c)));
        $c->definir(ConservationDonnees::class, static fn (Container $c): ConservationDonnees => new ConservationDonnees(
            $c->get(TiersDepot::class),
            $c->get(ParametreDepot::class),
            $c->get(GestionTiers::class),
            $registre->liensTiers($c),
        ));
        $c->definir(GestionDemo::class, static fn (Container $c): GestionDemo => new GestionDemo(
            $c->get(Connexion::class),
            $c->get(ParametreDepot::class),
            $c->get(UtilisateurDepot::class),
            $c->get(GestionTiers::class),
            $c->get(PhotoService::class),
            $c->get(JournalWriter::class),
            $registre->jeuxDemo($c),
        ));
        $c->definir(Publications::class, static fn (Container $c): Publications => new Publications($registre->publications($c)));
        $c->definir(GestionCorbeille::class, static fn (Container $c): GestionCorbeille => new GestionCorbeille(
            $registre->corbeilles($c),
            $c->get(ParametreDepot::class),
        ));
        $c->definir(GestionOrphelins::class, static fn (Container $c): GestionOrphelins => new GestionOrphelins(
            $c->get(Connexion::class),
            $c->get(FichierService::class),
            $c->get(ParametreDepot::class),
            $c->get(JournalWriter::class),
            $racine.'/var/uploads',
        ));
        $c->definir(GestionMaintenance::class, static fn (Container $c): GestionMaintenance => new GestionMaintenance(
            [$c->get(ControleFichiersAbsents::class), $c->get(ControleReferencesFichiers::class), $c->get(ControleCatalogue::class), ...$registre->controles($c)],
            $c->get(GestionOrphelins::class),
            $c->get(Traducteur::class),
        ));
        // Versions disponibles (modules.md §8) : catalogue officiel de noyau.json, sauf réglage
        // de la configuration (« mises_a_jour » : verifier, catalogue, cle_publique).
        // Revue Blobora des modules d'autres auteurs (ADR 0046) : clé de noyau.json, coupée par modules.revue_blobora.
        $c->definir(RevueBlobora::class, static function () use ($config): RevueBlobora {
            try {
                $noyau = LecteurManifeste::lireFichier(\dirname(__DIR__).'/noyau.json');
            } catch (\Throwable) {
                $noyau = null;
            }
            $cle = $config->get('modules.cle_revue', $noyau?->cleRevue);
            $active = $config->get('modules.revue_blobora', true);

            return new RevueBlobora(\is_string($cle) && '' !== $cle && !\in_array($active, [false, 0, '0', 'false', 'non', 'no'], true) ? $cle : null);
        });
        $c->definir(ConfianceModules::class, static fn (Container $c): ConfianceModules => new ConfianceModules($c->get(AuteursConfianceDepot::class), $c->get(RevueBlobora::class)));
        $c->definir(VerificationVersions::class, static function (Container $c) use ($config): VerificationVersions {
            try {
                $noyau = LecteurManifeste::lireFichier(\dirname(__DIR__).'/noyau.json');
            } catch (\Throwable) {
                $noyau = null;
            }
            $adresses = $config->get('mises_a_jour.catalogue', null === $noyau ? [] : $noyau->catalogue);
            $cle = $config->get('mises_a_jour.cle_publique', $noyau?->clePublique);
            // En test, rien ne part vers le vrai catalogue sauf si le test le demande.
            $verifier = $config->get('mises_a_jour.verifier', Environnement::Test !== $config->environnement());

            return new VerificationVersions(
                $c->get(ClientHttpInterface::class),
                $c->get(CatalogueDepot::class),
                $c->get(ModuleRegistry::class),
                $c->get(AuteursConfianceDepot::class),
                \is_array($adresses) ? array_values(array_filter($adresses, 'is_string')) : [],
                \is_string($cle) && '' !== $cle ? $cle : null,
                !\in_array($verifier, [false, 0, '0', 'false', 'non', 'no'], true),
                $c->get(RevueBlobora::class),
            );
        });
        // Modules téléchargés par l'assistant d'installation (mises-a-jour.md §11.2) : même catalogue
        // que la vérification des versions ; rien si la vérification est coupée.
        $c->definir(InstallationModules::class, static function (Container $c) use ($racine): InstallationModules {
            $verification = $c->get(VerificationVersions::class);

            return new InstallationModules($racine, $c->get(ClientHttpInterface::class), $verification->active() ? $verification->adresses() : [], $verification->clePublique());
        });
        // Mise à jour depuis l'interface (mises-a-jour.md, ADR 0040) : désactivable par la configuration.
        $c->definir(MisesAJour::class, static function (Container $c) use ($config, $racine): MisesAJour {
            $installer = $config->get('mises_a_jour.installer', true);

            return new MisesAJour(
                $racine,
                !\in_array($installer, [false, 0, '0', 'false', 'non', 'no'], true),
                $c->get(ClientHttpInterface::class),
                $c->get(Connexion::class),
                $c->get(Migrateur::class),
                $c->get(EtatModulesDepot::class),
                $c->get(ModuleRegistry::class),
                $c->get(ParametreDepot::class),
                $c->get(MisesAJourDepot::class),
                $c->get(UtilisateurDepot::class),
                $c->get(VerificationVersions::class)->clePublique(),
                $c->get(LoggerInterface::class),
                $c->get(AuteursConfianceDepot::class),
                false !== $config->get('modules.tiers', true),
                $c->get(RevueBlobora::class),
            );
        });
        $c->definir(Planificateur::class, static fn (Container $c): Planificateur => new Planificateur(
            $c->get(Connexion::class),
            [new PurgeSessions($c->get(Connexion::class)), new PurgeTentatives($c->get(TentativeDepot::class)), new PurgeJetons($c->get(JetonReinitialisationDepot::class)), new PurgeCorbeille($c->get(GestionCorbeille::class)),
                new Maintenance($c->get(GestionMaintenance::class)), new EnvoiEvenements($c->get(EvenementsDiffuses::class)), new EnvoiCourriels($c->get(Courriels::class)),
                new VerificationVersionsTache($c->get(VerificationVersions::class)), new EntretienMisesAJour($c->get(MisesAJour::class)), ...$registre->taches($c)],
            $c->get(LoggerInterface::class),
        ));
        $https = 'https' === parse_url($config->chaine('app.url'), PHP_URL_SCHEME);
        $c->definir(SessionMiddleware::class, static fn (Container $c): SessionMiddleware => new SessionMiddleware(
            $c->get(\Blobora\Core\Infrastructure\Persistence\SessionDepot::class),
            $c->get(UtilisateurDepot::class),
            $c->get(ParametreDepot::class),
            $c->get(LoggerInterface::class),
            $https,
        ));

        $routes = $c->get(RouteCollection::class);
        if ($config->estInstallee()) {
            $this->routesNoyau($routes);
            $registre->enregistrerRoutes($routes);
        } else {
            // Routes de l'assistant : elles n'existent pas une fois le portail installé (ACCEPTANCE_TESTS 2.7).
            $routes->groupe('', static function (RouteCollection $r): void {
                $r->get('/install', [InstallationController::class, 'afficher'], ['nom' => 'core.installation', 'public' => true]);
                $r->post('/install', [InstallationController::class, 'traiter'], ['nom' => 'core.installation.traiter', 'public' => true]);
            }, [], 'core');
        }
    }

    /**
     * Modules tiers acceptés par un administrateur (table `modules`, ADR 0037).
     *
     * @return array<string, string> id => version acceptée
     */
    private function tiersAcceptes(Container $c): array
    {
        if (!$this->config->estInstallee() || '' === $this->config->chaine('db.dsn')) {
            return [];
        }
        try {
            $connexion = $c->get(Connexion::class);
            if (!$connexion->tableExiste('modules')) {
                return [];
            }

            $acceptes = [];
            foreach ($connexion->pdo()->query("SELECT id, tiers_accepte_version FROM modules WHERE origine = 'tiers' AND tiers_accepte_le IS NOT NULL")->fetchAll(\PDO::FETCH_NUM) as [$id, $version]) {
                $acceptes[(string) $id] = (string) $version;
            }

            return $acceptes;
        } catch (\PDOException) {
            return [];
        }
    }

    /**
     * Modules à activer : `parametres.modules_actifs` si la table existe, sinon
     * la liste par défaut de la configuration (installation, tests).
     *
     * @return list<string>
     */
    private function modulesDemandes(Container $c): array
    {
        $defaut = $this->config->modulesParDefaut();
        if (!$this->config->estInstallee() || '' === $this->config->chaine('db.dsn')) {
            return $defaut;
        }
        try {
            $connexion = $c->get(Connexion::class);
            if (!$connexion->tableExiste('parametres')) {
                return $defaut;
            }
            $requete = $connexion->pdo()->prepare('SELECT valeur FROM parametres WHERE cle = :cle');
            $requete->execute(['cle' => 'modules.actifs']);
            $valeur = $requete->fetchColumn();
            if (!\is_string($valeur)) {
                return $defaut;
            }
            $liste = json_decode($valeur, true);

            return \is_array($liste) ? array_values(array_map('strval', $liste)) : $defaut;
        } catch (\PDOException $e) {
            $c->get(LoggerInterface::class)->error('Base de données injoignable au démarrage : {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return $defaut;
        }
    }

    /**
     * @param array<string, list<string>> $a
     * @param array<string, list<string>> $b
     *
     * @return array<string, list<string>>
     */
    private static function fusionnerMatrices(array $a, array $b): array
    {
        foreach ($b as $role => $permissions) {
            $a[$role] = array_values(array_unique([...($a[$role] ?? []), ...$permissions]));
        }

        return $a;
    }

    private function routesNoyau(RouteCollection $routes): void
    {
        $routes->groupe('', static function (RouteCollection $r): void {
            $r->get('/', [AccueilController::class, 'index'], ['nom' => 'core.accueil']);
            // Navigation par espaces (ADR 0026) : tableau de bord d'un espace, Ajouter et Plus du téléphone, recherche, Administration.
            $r->get('/espaces/{id:[a-z][a-z0-9_]{1,29}}', [AccueilController::class, 'espace'], ['nom' => 'core.espace']);
            $r->get('/ajouter', [AccueilController::class, 'ajouter'], ['nom' => 'core.ajouter']);
            $r->get('/menu', [AccueilController::class, 'menu'], ['nom' => 'core.menu']);
            $r->get('/recherche', [RechercheController::class, 'index'], ['nom' => 'core.recherche']);
            $r->get('/admin', [AdministrationController::class, 'index'], ['nom' => 'core.administration', 'permission' => PermissionsNoyau::ADMINISTRATION_ACCEDER]);
            $r->get('/a-propos', [AProposController::class, 'index'], ['nom' => 'core.a_propos']);
            $r->get('/a-propos/changelog', [AProposController::class, 'changelog'], ['nom' => 'core.a_propos.changelog']);
            $r->get('/sante', [SanteController::class, 'index'], ['nom' => 'core.sante', 'public' => true]);
            // Hors production, les moteurs de recherche n'indexent rien (environnements.md §6).
            $r->get('/robots.txt', [RobotsController::class, 'index'], ['nom' => 'core.robots', 'public' => true]);
            // Application installable (PWA) : demandées par le navigateur avant toute connexion.
            $r->get('/manifest.webmanifest', [PwaController::class, 'manifeste'], ['nom' => 'core.pwa.manifeste', 'public' => true]);
            $r->get('/pwa/icone-{taille:192|512}.png', [PwaController::class, 'icone'], ['nom' => 'core.pwa.icone', 'public' => true]);
            $r->get('/sw.js', [PwaController::class, 'serviceWorker'], ['nom' => 'core.pwa.service_worker', 'public' => true]);
            $r->get('/hors-ligne', [PwaController::class, 'horsLigne'], ['nom' => 'core.pwa.hors_ligne', 'public' => true]);
            // Installer le portail sur le téléphone (phase 28) : marche à suivre, sans script.
            $r->get('/app', [PwaController::class, 'installer'], ['nom' => 'core.pwa.app']);

            $r->get('/connexion', [ConnexionController::class, 'formulaire'], ['nom' => 'core.connexion', 'public' => true]);
            $r->post('/connexion', [ConnexionController::class, 'connecter'], ['nom' => 'core.connexion.envoyer', 'public' => true]);
            $r->post('/deconnexion', [ConnexionController::class, 'deconnecter'], ['nom' => 'core.deconnexion', 'permission' => PermissionsNoyau::COMPTE_PERSONNEL]);
            $r->get('/mot-de-passe', [MotDePasseController::class, 'formulaire'], ['nom' => 'core.mot_de_passe', 'permission' => PermissionsNoyau::COMPTE_PERSONNEL]);
            $r->post('/mot-de-passe', [MotDePasseController::class, 'changer'], ['nom' => 'core.mot_de_passe.changer', 'permission' => PermissionsNoyau::COMPTE_PERSONNEL]);
            // Mot de passe oublié (CORE-43) : pages publiques, 404 quand la fonction est indisponible. Tout jeton mal
            // formé (lien tronqué par une messagerie) mène au même message « lien plus valable ».
            $r->get('/mot-de-passe/oublie', [MotDePasseOublieController::class, 'formulaire'], ['nom' => 'core.mot_de_passe_oublie', 'public' => true]);
            $r->post('/mot-de-passe/oublie', [MotDePasseOublieController::class, 'demander'], ['nom' => 'core.mot_de_passe_oublie.demander', 'public' => true]);
            $r->get('/mot-de-passe/nouveau/{jeton:[^/]{1,200}}', [MotDePasseOublieController::class, 'lien'], ['nom' => 'core.mot_de_passe_oublie.lien', 'public' => true]);
            $r->post('/mot-de-passe/nouveau/{jeton:[^/]{1,200}}', [MotDePasseOublieController::class, 'enregistrer'], ['nom' => 'core.mot_de_passe_oublie.enregistrer', 'public' => true]);

            // Réauthentification dans l'écran lui-même : fonctionne même si la mise à jour crée les tables de session.
            $r->get('/mise-a-jour', [MiseAJourController::class, 'afficher'], ['nom' => 'core.mise_a_jour', 'public' => true]);
            $r->post('/mise-a-jour', [MiseAJourController::class, 'appliquer'], ['nom' => 'core.mise_a_jour.appliquer', 'public' => true]);
            // Déclaration de l'environnement d'un portail installé avant cette fonction (environnements.md §3.1).
            $r->post('/mise-a-jour/environnement', [MiseAJourController::class, 'declarerEnvironnement'], ['nom' => 'core.mise_a_jour.environnement', 'public' => true]);

            $fiche = '/tiers/{id:\d+}';
            $r->get('/tiers', [TiersController::class, 'liste'], ['nom' => 'core.tiers', 'permission' => PermissionsNoyau::TIERS_CONSULTER]);
            $r->get('/tiers/export', [TiersController::class, 'exporter'], ['nom' => 'core.tiers.export', 'permission' => PermissionsNoyau::TIERS_EXPORTER]);
            $r->get('/tiers/a-anonymiser', [TiersController::class, 'aAnonymiser'], ['nom' => 'core.tiers.a_anonymiser', 'permission' => PermissionsNoyau::TIERS_ANONYMISER]);
            $r->post('/tiers/a-anonymiser', [TiersController::class, 'anonymiserSelection'], ['nom' => 'core.tiers.anonymiser_selection', 'permission' => PermissionsNoyau::TIERS_ANONYMISER]);
            $r->get('/tiers/nouveau', [TiersController::class, 'nouveau'], ['nom' => 'core.tiers.nouveau', 'permission' => PermissionsNoyau::TIERS_CREER]);
            $r->post('/tiers', [TiersController::class, 'creer'], ['nom' => 'core.tiers.creer', 'permission' => PermissionsNoyau::TIERS_CREER]);
            $r->get($fiche, [TiersController::class, 'fiche'], ['nom' => 'core.tiers.fiche', 'permission' => PermissionsNoyau::TIERS_CONSULTER]);
            $r->get($fiche.'/modifier', [TiersController::class, 'edition'], ['nom' => 'core.tiers.edition', 'permission' => PermissionsNoyau::TIERS_MODIFIER]);
            $r->post($fiche, [TiersController::class, 'enregistrer'], ['nom' => 'core.tiers.enregistrer', 'permission' => PermissionsNoyau::TIERS_MODIFIER]);
            $r->post($fiche.'/compte', [TiersController::class, 'lierCompte'], ['nom' => 'core.tiers.compte', 'permission' => PermissionsNoyau::UTILISATEURS_GERER]);
            $r->get($fiche.'/donnees', [TiersController::class, 'donnees'], ['nom' => 'core.tiers.donnees', 'permission' => PermissionsNoyau::TIERS_EXPORTER]);
            $r->post($fiche.'/anonymiser', [TiersController::class, 'anonymiser'], ['nom' => 'core.tiers.anonymiser', 'permission' => PermissionsNoyau::TIERS_ANONYMISER]);

            $gerer = ['permission' => PermissionsNoyau::UTILISATEURS_GERER];
            $r->get('/admin/utilisateurs', [UtilisateursController::class, 'liste'], ['nom' => 'core.utilisateurs'] + $gerer);
            $r->get('/admin/utilisateurs/nouveau', [UtilisateursController::class, 'nouveau'], ['nom' => 'core.utilisateurs.nouveau'] + $gerer);
            $r->post('/admin/utilisateurs', [UtilisateursController::class, 'creer'], ['nom' => 'core.utilisateurs.creer'] + $gerer);
            $r->get('/admin/utilisateurs/{id:\d+}', [UtilisateursController::class, 'fiche'], ['nom' => 'core.utilisateurs.fiche'] + $gerer);
            $r->post('/admin/utilisateurs/{id:\d+}', [UtilisateursController::class, 'modifier'], ['nom' => 'core.utilisateurs.modifier'] + $gerer);
            foreach (['desactiver', 'reactiver', 'mot-de-passe', 'sessions', 'anonymiser', 'invitation'] as $action) {
                $r->post('/admin/utilisateurs/{id:\d+}/'.$action, [UtilisateursController::class, str_replace('-', '', lcfirst(ucwords($action, '-')))], ['nom' => 'core.utilisateurs.'.str_replace('-', '_', $action)] + $gerer);
            }

            $parametres = ['permission' => PermissionsNoyau::PARAMETRES_GERER];
            // Paramètres généraux : sommaire puis une sous-page par sujet, chacune avec son enregistrement.
            $r->get('/admin/parametres', [ParametresController::class, 'sommaire'], ['nom' => 'core.parametres'] + $parametres);
            foreach (ParametresController::PAGES as $page) {
                $methode = ucfirst($page);
                $droit = 'modules' === $page ? ['permission' => PermissionsNoyau::MODULES_GERER] : $parametres;
                $r->get('/admin/parametres/'.$page, 'modules' === $page ? [ModulesController::class, 'liste'] : [ParametresController::class, $page], ['nom' => 'core.parametres.'.$page] + $droit);
                $r->post('/admin/parametres/'.$page, [ParametresController::class, 'enregistrer'.$methode], ['nom' => 'core.parametres.'.$page.'.enregistrer'] + $droit);
            }
            $r->post('/admin/parametres/courriels/test', [ParametresController::class, 'testerCourriels'], ['nom' => 'core.parametres.courriels.test'] + $parametres);
            $r->post('/admin/parametres/courriels/{id:\d+}/renvoyer', [ParametresController::class, 'renvoyerCourriel'], ['nom' => 'core.parametres.courriels.renvoyer'] + $parametres);
            // Page Modules (docs/specifications/modules.md §5 à §7) : activer ou désactiver un module, après confirmation.
            $modules = ['permission' => PermissionsNoyau::MODULES_GERER];
            $r->get('/admin/parametres/modules/lot', [ModulesController::class, 'confirmerLot'], ['nom' => 'core.modules.lot'] + $modules);
            $r->post('/admin/parametres/modules/lot', [ModulesController::class, 'appliquerLot'], ['nom' => 'core.modules.lot.appliquer'] + $modules);
            // Mise à jour du portail depuis l'interface (mises-a-jour.md §15, ADR 0040).
            $installer = ['permission' => PermissionsNoyau::MISES_A_JOUR_INSTALLER];
            $r->get(MisesAJourController::PAGE, [MisesAJourController::class, 'confirmation'], ['nom' => 'core.mises_a_jour'] + $installer);
            $r->post(MisesAJourController::PAGE, [MisesAJourController::class, 'lancer'], ['nom' => 'core.mises_a_jour.lancer'] + $installer);
            // Ajouter un module par téléversement d'une archive signée (mises-a-jour.md §12.2).
            $r->get(MisesAJourController::AJOUTER, [MisesAJourController::class, 'ajouter'], ['nom' => 'core.mises_a_jour.ajouter'] + $installer);
            $r->post(MisesAJourController::AJOUTER, [MisesAJourController::class, 'televerser'], ['nom' => 'core.mises_a_jour.ajouter.televerser'] + $installer);
            $r->post(MisesAJourController::AJOUTER.'/confirmer', [MisesAJourController::class, 'confirmerAjout'], ['nom' => 'core.mises_a_jour.ajouter.confirmer'] + $installer);
            $r->get(MisesAJourController::RETOUR, [MisesAJourController::class, 'confirmationRetour'], ['nom' => 'core.mises_a_jour.retour'] + $installer);
            $r->post(MisesAJourController::RETOUR, [MisesAJourController::class, 'lancerRetour'], ['nom' => 'core.mises_a_jour.retour.lancer'] + $installer);
            $r->get(MisesAJourController::PAGE.'/{uuid:[0-9a-f-]{36}}', [MisesAJourController::class, 'progression'], ['nom' => 'core.mises_a_jour.progression'] + $installer);
            // Autorisée par le jeton de l'opération (cookie SameSite=Strict + en-tête), pas par la session :
            // elle doit répondre pendant la maintenance et après le remplacement du code.
            $r->post(MisesAJourController::ETAPE, [MisesAJourController::class, 'etape'], ['nom' => 'core.mises_a_jour.etape', 'public' => true, 'sans_csrf' => true]);
            $r->get('/admin/parametres/modules/auteurs', [ModulesController::class, 'auteurs'], ['nom' => 'core.modules.auteurs'] + $modules);
            $r->post('/admin/parametres/modules/auteurs', [ModulesController::class, 'ajouterAuteur'], ['nom' => 'core.modules.auteurs.ajouter'] + $modules);
            $r->post('/admin/parametres/modules/auteurs/{id:\d+}/retirer', [ModulesController::class, 'retirerAuteur'], ['nom' => 'core.modules.auteurs.retirer'] + $modules);
            $r->get('/admin/parametres/modules/{id:[a-z][a-z0-9_]{1,29}}/details', [ModulesController::class, 'details'], ['nom' => 'core.modules.details'] + $modules);
            $r->get('/admin/parametres/modules/{id:[a-z][a-z0-9_]{1,29}}/accepter', [ModulesController::class, 'confirmerAcceptation'], ['nom' => 'core.modules.accepter'] + $modules);
            $r->post('/admin/parametres/modules/{id:[a-z][a-z0-9_]{1,29}}/accepter', [ModulesController::class, 'accepter'], ['nom' => 'core.modules.accepter.confirmer'] + $modules);
            foreach (['activer' => 'Activation', 'desactiver' => 'Desactivation'] as $action => $nom) {
                $r->get('/admin/parametres/modules/{id:[a-z][a-z0-9_]{1,29}}/'.$action, [ModulesController::class, 'confirmer'.$nom], ['nom' => 'core.modules.'.$action] + $modules);
                $r->post('/admin/parametres/modules/{id:[a-z][a-z0-9_]{1,29}}/'.$action, [ModulesController::class, $action], ['nom' => 'core.modules.'.$action.'.confirmer'] + $modules);
            }
            $maintenance = ['permission' => PermissionsNoyau::MAINTENANCE_GERER];
            $r->get('/admin/maintenance', [MaintenanceController::class, 'page'], ['nom' => 'core.entretien'] + $maintenance);
            $r->post('/admin/maintenance/controles/{code:[a-z]+\.[a-z_]+}', [MaintenanceController::class, 'reparer'], ['nom' => 'core.entretien.reparer'] + $maintenance);
            $r->post('/admin/maintenance/orphelins/rechercher', [MaintenanceController::class, 'rechercherOrphelins'], ['nom' => 'core.entretien.orphelins.rechercher'] + $maintenance);
            $r->post('/admin/maintenance/orphelins/supprimer', [MaintenanceController::class, 'purgerOrphelins'], ['nom' => 'core.entretien.orphelins.supprimer'] + $maintenance);
            $r->post('/admin/maintenance/taches', [MaintenanceController::class, 'lancerTaches'], ['nom' => 'core.entretien.taches'] + $maintenance);
            $r->post('/admin/maintenance/jeton-cron', [MaintenanceController::class, 'genererJetonCron'], ['nom' => 'core.entretien.jeton_cron'] + $maintenance);
            $r->post('/admin/maintenance/envois-retenus/abandonner', [MaintenanceController::class, 'abandonnerRetenus'], ['nom' => 'core.entretien.envois_retenus.abandonner'] + $maintenance);
            // Sauvegardes de mise à jour (mises-a-jour.md §9.1) : réservées à qui peut mettre à jour (administrateur).
            $r->post('/admin/maintenance/sauvegardes/{uuid:[0-9a-f-]{36}}/telecharger', [MaintenanceController::class, 'telechargerSauvegarde'], ['nom' => 'core.entretien.sauvegardes.telecharger', 'permission' => PermissionsNoyau::MISES_A_JOUR_INSTALLER]);
            $r->post('/admin/maintenance/sauvegardes/{uuid:[0-9a-f-]{36}}/supprimer', [MaintenanceController::class, 'supprimerSauvegarde'], ['nom' => 'core.entretien.sauvegardes.supprimer', 'permission' => PermissionsNoyau::MISES_A_JOUR_INSTALLER]);
            $demo = ['permission' => PermissionsNoyau::DEMO_GERER];
            $r->get('/admin/demo', [DemoController::class, 'page'], ['nom' => 'core.demo'] + $demo);
            $r->post('/admin/demo/charger', [DemoController::class, 'charger'], ['nom' => 'core.demo.charger'] + $demo);
            $r->post('/admin/demo/supprimer', [DemoController::class, 'supprimer'], ['nom' => 'core.demo.supprimer'] + $demo);
            $r->get('/admin/public', [ConsultationPubliqueController::class, 'formulaire'], ['nom' => 'core.public'] + $parametres);
            $r->post('/admin/public', [ConsultationPubliqueController::class, 'enregistrer'], ['nom' => 'core.public.enregistrer'] + $parametres);
            $applications = ['permission' => PermissionsNoyau::APPLICATIONS_GERER];
            $application = '/admin/applications/{id:\\d+}';
            $r->get('/admin/applications', [ApplicationsController::class, 'liste'], ['nom' => 'core.applications'] + $applications);
            $r->get('/admin/applications/nouvelle', [ApplicationsController::class, 'nouvelle'], ['nom' => 'core.applications.nouvelle'] + $applications);
            $r->post('/admin/applications', [ApplicationsController::class, 'creer'], ['nom' => 'core.applications.creer'] + $applications);
            $r->get('/admin/applications/proposee', [ApplicationsController::class, 'proposee'], ['nom' => 'core.applications.proposee'] + $applications);
            $r->post('/admin/applications/proposee', [ApplicationsController::class, 'creerProposee'], ['nom' => 'core.applications.creer_proposee'] + $applications);
            $r->get($application, [ApplicationsController::class, 'fiche'], ['nom' => 'core.applications.fiche'] + $applications);
            $r->post($application, [ApplicationsController::class, 'modifier'], ['nom' => 'core.applications.modifier'] + $applications);
            $r->post($application.'/secret', [ApplicationsController::class, 'renouvelerSecret'], ['nom' => 'core.applications.secret'] + $applications);
            $r->post($application.'/supprimer', [ApplicationsController::class, 'supprimer'], ['nom' => 'core.applications.supprimer'] + $applications);
            $groupes = ['permission' => PermissionsNoyau::GROUPES_GERER];
            $groupe = '/admin/groupes/{id:\\d+}';
            $r->get('/admin/groupes', [GroupesController::class, 'liste'], ['nom' => 'core.groupes'] + $groupes);
            $r->post('/admin/groupes/prefixe', [GroupesController::class, 'prefixe'], ['nom' => 'core.groupes.prefixe'] + $groupes);
            $r->get('/admin/groupes/nouveau', [GroupesController::class, 'nouveau'], ['nom' => 'core.groupes.nouveau'] + $groupes);
            $r->post('/admin/groupes', [GroupesController::class, 'creer'], ['nom' => 'core.groupes.creer'] + $groupes);
            $r->get($groupe, [GroupesController::class, 'fiche'], ['nom' => 'core.groupes.fiche'] + $groupes);
            $r->post($groupe, [GroupesController::class, 'modifier'], ['nom' => 'core.groupes.modifier'] + $groupes);
            // Fournisseur d'identité OpenID Connect (ADR 0023) : droits vérifiés par le contrôleur ;
            // « jeton » et « utilisateur » sont appelés de serveur à serveur (secret ou jeton, sans session ni CSRF).
            $r->get('/.well-known/openid-configuration', [IdentiteController::class, 'decouverte'], ['nom' => 'core.identite.decouverte', 'public' => true]);
            $r->get('/oidc/cles', [IdentiteController::class, 'cles'], ['nom' => 'core.identite.cles', 'public' => true]);
            $r->get('/oidc/autoriser', [IdentiteController::class, 'autoriser'], ['nom' => 'core.identite.autoriser', 'public' => true]);
            $r->post('/oidc/jeton', [IdentiteController::class, 'jeton'], ['nom' => 'core.identite.jeton', 'public' => true, 'sans_csrf' => true]);
            $r->ajouter(['GET', 'POST'], '/oidc/utilisateur', [IdentiteController::class, 'infos'], ['nom' => 'core.identite.utilisateur', 'public' => true, 'sans_csrf' => true]);
            $r->get('/api/v1/public/sante', [ConsultationPubliqueController::class, 'sante'], ['nom' => 'core.api.public.sante', 'public' => true, 'middlewares' => [ConsultationPubliqueMiddleware::class]]);

            $listes = ['permission' => PermissionsNoyau::LISTES_GERER];
            $liste = '/admin/listes/{code:[a-z][a-z0-9_]{1,29}\.[a-z][a-z0-9_]{1,49}}';
            $r->get('/admin/listes', [ListesController::class, 'index'], ['nom' => 'core.listes'] + $listes);
            $r->get($liste, [ListesController::class, 'liste'], ['nom' => 'core.listes.liste'] + $listes);
            $r->post($liste.'/valeurs', [ListesController::class, 'ajouter'], ['nom' => 'core.listes.ajouter'] + $listes);
            $r->get($liste.'/valeurs/{id:\d+}', [ListesController::class, 'valeur'], ['nom' => 'core.listes.valeur'] + $listes);
            $r->post($liste.'/valeurs/{id:\d+}', [ListesController::class, 'modifier'], ['nom' => 'core.listes.modifier'] + $listes);
            foreach (['desactiver', 'reactiver', 'monter', 'descendre', 'supprimer', 'fusionner'] as $action) {
                $r->post($liste.'/valeurs/{id:\d+}/'.$action, [ListesController::class, $action], ['nom' => 'core.listes.'.$action] + $listes);
            }

            $journal = ['permission' => PermissionsNoyau::JOURNAL_CONSULTER];
            $champs = ['permission' => PermissionsNoyau::CHAMPS_GERER];
            $champ = '/admin/champs/{id:\d+}';
            $r->get('/admin/champs', [ChampsController::class, 'index'], ['nom' => 'core.champs'] + $champs);
            $r->get('/admin/champs/nouveau/{cible:[a-z][a-z0-9_]{1,29}\.[a-z][a-z0-9_]{1,30}}', [ChampsController::class, 'nouveau'], ['nom' => 'core.champs.nouveau'] + $champs);
            $r->post('/admin/champs/nouveau/{cible:[a-z][a-z0-9_]{1,29}\.[a-z][a-z0-9_]{1,30}}', [ChampsController::class, 'creer'], ['nom' => 'core.champs.creer'] + $champs);
            $r->get($champ, [ChampsController::class, 'fiche'], ['nom' => 'core.champs.fiche'] + $champs);
            $r->post($champ, [ChampsController::class, 'modifier'], ['nom' => 'core.champs.modifier'] + $champs);
            foreach (['monter', 'descendre', 'desactiver', 'reactiver', 'supprimer'] as $action) {
                $r->post($champ.'/'.$action, [ChampsController::class, $action], ['nom' => 'core.champs.'.$action] + $champs);
            }

            $corbeille = ['permission' => PermissionsNoyau::CORBEILLE_GERER];
            $element = '/corbeille/{type:[a-z][a-z0-9_]{1,29}\.[a-z][a-z0-9_]{1,30}}/{id:\d+}';
            $r->get('/corbeille', [CorbeilleController::class, 'liste'], ['nom' => 'core.corbeille'] + $corbeille);
            $r->post($element.'/restaurer', [CorbeilleController::class, 'restaurer'], ['nom' => 'core.corbeille.restaurer'] + $corbeille);
            $r->post($element.'/supprimer', [CorbeilleController::class, 'supprimer'], ['nom' => 'core.corbeille.supprimer'] + $corbeille);

            $vues = ['permission' => PermissionsNoyau::COMPTE_PERSONNEL];
            $r->post('/vues', [VuesController::class, 'enregistrer'], ['nom' => 'core.vues.enregistrer'] + $vues);
            $r->post('/vues/{id:\d+}/supprimer', [VuesController::class, 'supprimer'], ['nom' => 'core.vues.supprimer'] + $vues);

            $r->get('/admin/journal', [JournalController::class, 'liste'], ['nom' => 'core.journal'] + $journal);
            $r->get('/journal/{type:[a-z][a-z0-9_.]{0,39}}/{id:\d+}', [JournalController::class, 'historique'], ['nom' => 'core.journal.historique'] + $journal);

            // Images : droits vérifiés par le contrôleur (fichier public, ou utilisateur connecté).
            $r->get('/media/{uuid:[a-f0-9-]{36}}', [MediaController::class, 'original'], ['nom' => 'core.media', 'public' => true]);
            $r->get('/media/{uuid:[a-f0-9-]{36}}/miniature', [MediaController::class, 'miniature'], ['nom' => 'core.media.miniature', 'public' => true]);

            $r->get('/cron/{jeton:[a-f0-9]{64}}', [CronController::class, 'executer'], ['nom' => 'core.cron', 'public' => true]);
        }, [], 'core');
    }

    /**
     * Après l'envoi de la réponse (public/index.php) : diffuse les événements
     * émis pendant la requête, sans faire attendre la personne (ADR 0024).
     * Un échec est réessayé par la tâche planifiée.
     */
    public function terminer(): void
    {
        try {
            if ($this->conteneur->estConstruit(EvenementsDiffuses::class) && $this->conteneur->get(EvenementsDiffuses::class)->aEnvoyer()) {
                $this->conteneur->get(EvenementsDiffuses::class)->envoyerEnAttente();
            }
        } catch (\Throwable $e) {
            $this->conteneur->get(LoggerInterface::class)->error('Envoi des événements après la réponse : {message}', ['message' => $e->getMessage()]);
        }
        try {
            // Environnement différent du dernier connu de la base : journalisé (ADR 0043). Seulement quand
            // la requête a lu les paramètres : aucune requête de plus pour les autres.
            if ($this->conteneur->estConstruit(ParametreDepot::class)) {
                $this->conteneur->get(GestionEnvironnement::class)->constater();
            }
        } catch (\Throwable $e) {
            $this->conteneur->get(LoggerInterface::class)->error('Suivi de l\'environnement : {message}', ['message' => $e->getMessage()]);
        }
        try {
            if ($this->conteneur->estConstruit(Courriels::class) && $this->conteneur->get(Courriels::class)->aEnvoyer()) {
                $this->conteneur->get(Courriels::class)->envoyerEnAttente();
            }
        } catch (\Throwable $e) {
            $this->conteneur->get(LoggerInterface::class)->error('Envoi des courriels après la réponse : {message}', ['message' => $e->getMessage()]);
        }
    }

    public function handle(Request $requete): Response
    {
        try {
            $this->demarrer();
        } catch (\Throwable $e) {
            return $this->reponseErreur($requete, $e);
        }
        $this->conteneur->get(Emetteur::class)->surRequete($requete);

        $pipeline = (new Pipeline())
            ->ajouter(new SecurityHeadersMiddleware(
                'https' === parse_url($this->config->chaine('app.url'), PHP_URL_SCHEME),
                !$this->conteneur->get(GardeEnvironnement::class)->autorise(Effet::IndexationPublique),
            ));
        $avecBase = $this->config->estInstallee() && '' !== $this->config->chaine('db.dsn');
        if ($avecBase) {
            $pipeline->ajouter(new MaintenanceMiddleware(
                $this->conteneur->get(Migrateur::class),
                $this->conteneur->get(Vues::class),
                $this->conteneur->get(LoggerInterface::class),
                $this->racine.'/var/maintenance.json',
            ));
            $pipeline->ajouter($this->conteneur->get(SessionMiddleware::class));
        } else {
            $pipeline->ajouter(new ContexteAnonymeMiddleware());
        }

        try {
            // Les erreurs sont converties en réponse à l'intérieur du pipeline :
            // les pages d'erreur reçoivent ainsi les en-têtes de sécurité et les cookies de session.
            return $pipeline->executer($requete, function (Request $r) use ($avecBase): Response {
                try {
                    return $this->dispatcher($r->avecAttribut('_verifier_csrf', $avecBase));
                } catch (\Throwable $e) {
                    return $this->reponseErreur($r, $e);
                }
            });
        } catch (\Throwable $e) {
            return $this->reponseErreur($requete, $e);
        }
    }

    private function dispatcher(Request $requete): Response
    {
        if (!$this->config->estInstallee() && !str_starts_with($requete->chemin(), '/install')) {
            return $this->versInstallation($requete);
        }

        [$route, $parametres] = $this->routes()->resoudre($requete->methode(), $requete->chemin());
        $requete = $requete->avecAttribut('_route', $route)->avecAttribut('_route_params', $parametres);

        // Envoi plus lourd que post_max_size : PHP a jeté tout le corps (jeton CSRF compris).
        // On l'explique (413) au lieu de répondre « jeton invalide ».
        if ('POST' === $requete->methode() && [] === $requete->toutPost() && [] === $requete->fichiers()
            && LimitesEnvoi::corpsRejete((int) $requete->serveur('CONTENT_LENGTH', 0))) {
            throw new HttpException(413);
        }

        // Route trouvée (sinon 404/405 ci-dessus), puis jeton anti-CSRF, puis droits.
        if (true === $requete->attribut('_verifier_csrf') && !$route->sansCsrf()) {
            CsrfMiddleware::verifier($requete);
        }
        $refus = $this->controlerAcces($requete, $route);
        if (null !== $refus) {
            return $refus;
        }

        $pipeline = new Pipeline();
        foreach ($route->middlewares() as $middleware) {
            $pipeline->ajouter(\is_string($middleware) ? $this->conteneur->get($middleware) : $middleware);
        }

        return $pipeline->executer($requete, function (Request $r) use ($route): Response {
            $gestionnaire = $route->gestionnaire();
            if ($gestionnaire instanceof \Closure) {
                $reponse = $gestionnaire($r, ...array_values($r->parametresRoute()));
            } else {
                [$classe, $methode] = $gestionnaire;
                $reponse = $this->conteneur->get($classe)->{$methode}($r, ...array_values($r->parametresRoute()));
            }
            if (!$reponse instanceof Response) {
                throw new \LogicException(sprintf('Le gestionnaire de la route "%s" doit retourner une Response.', $route->motif()));
            }

            return $reponse;
        });
    }

    /**
     * Contrôle d'accès côté serveur, avant tout contrôleur (SECURITY.md §2) :
     * connexion exigée sauf route publique, changement de mot de passe imposé,
     * puis permission de la route vérifiée par la Policy.
     */
    private function controlerAcces(Request $requete, Route $route): ?Response
    {
        if ($route->estPublique()) {
            return null;
        }
        $contexte = $requete->attribut(ContexteSession::ATTRIBUT);
        $utilisateur = $contexte instanceof ContexteSession ? $contexte->utilisateur() : null;
        if (null === $utilisateur) {
            if ('GET' === $requete->methode() && !$requete->attendJson()) {
                return Response::redirection('/connexion?retour='.rawurlencode($requete->chemin()));
            }
            throw HttpException::nonAuthentifie();
        }
        $autoriseesAvantChangement = ['core.mot_de_passe', 'core.mot_de_passe.changer', 'core.deconnexion'];
        if ($utilisateur->doitChangerMotDePasse && !\in_array($route->nom(), $autoriseesAvantChangement, true)) {
            if ('GET' === $requete->methode() && !$requete->attendJson()) {
                return Response::redirection('/mot-de-passe');
            }
            throw HttpException::interdit();
        }
        if (null !== $route->permission() && !$this->conteneur->get(Policy::class)->autorise($utilisateur, $route->permission())) {
            throw HttpException::interdit();
        }

        return null;
    }

    /**
     * Environnement pour la mise en page : bandeau, préfixe des titres et du nom de l'application
     * (environnements.md §7). Rien n'est affiché en production.
     *
     * @return array{code: string, libelle: string, production: bool, declare: bool, couleur: string, prefixe: string, relachements: list<string>}
     */
    public function environnementAffiche(): array
    {
        $garde = $this->conteneur()->get(GardeEnvironnement::class);
        $traducteur = $this->conteneur->get(Traducteur::class);
        $environnement = $garde->environnement();
        $libelle = $traducteur->t($environnement->libelle());

        return [
            'code' => $environnement->value,
            'libelle' => $libelle,
            'production' => $environnement->estProduction(),
            'declare' => $garde->declare(),
            'couleur' => match ($environnement->politique()) {
                Politique::Preproduction => 'preproduction',
                Politique::Developpement => 'developpement',
                default => 'test',
            },
            'prefixe' => $garde->prefixe($libelle),
            'relachements' => array_map(static fn (Effet $e): string => $traducteur->t('core.environnement.relachements.'.$e->value), $this->effetsReelsSignales($garde)),
        ];
    }

    /**
     * Effets rappelés dans le bandeau : ceux qu'une surcharge relâche, plus la publication du catalogue
     * quand elle est réelle et qu'un module actif la déclare (ADR 0047).
     *
     * @return list<Effet>
     */
    private function effetsReelsSignales(GardeEnvironnement $garde): array
    {
        $effets = $garde->relachements();
        $effet = Effet::PublicationCatalogue;
        if (!$garde->environnement()->estProduction() && $garde->autorise($effet) && !\in_array($effet, $effets, true)) {
            foreach ($this->modules()->actifs() as $module) {
                if ($module instanceof ModuleAbstrait && \in_array($effet->value, $module->manifeste()->effets ?? [], true)) {
                    $effets[] = $effet;
                    break;
                }
            }
        }

        return $effets;
    }

    /**
     * Nom et logo du portail pour la mise en page (vides si la base n'est pas joignable).
     *
     * @return array{nom: ?string, logo: ?string, demo: bool}
     */
    public function portail(): array
    {
        if (!$this->config->estInstallee() || '' === $this->config->chaine('db.dsn')) {
            return ['nom' => null, 'logo' => null, 'demo' => false];
        }
        try {
            $parametres = $this->conteneur->get(ParametreDepot::class);
            $nom = $parametres->lire('portail.nom');
            $logo = $parametres->lire('portail.logo');

            // « demo » : bannière du mode démonstration sur toutes les pages (SPECIFICATION.md §22.5).
            return ['nom' => \is_string($nom) ? $nom : null, 'logo' => \is_string($logo) ? $logo : null, 'demo' => true === $parametres->lire(GestionDemo::PARAMETRE, false)];
        } catch (\PDOException) {
            return ['nom' => null, 'logo' => null, 'demo' => false];
        }
    }

    /**
     * Vocabulaire en vigueur (SPECIFICATION.md §17 bis) : choix de l'administrateur,
     * sinon propositions des modules actifs, sinon termes neutres du noyau.
     */
    public function vocabulaire(): Vocabulaire
    {
        $propositions = [];
        if ($this->conteneur->estConstruit(ModuleRegistry::class) || $this->config->estInstallee()) {
            try {
                foreach ($this->conteneur->get(ModuleRegistry::class)->actifs() as $module) {
                    $manifeste = $module instanceof ModuleAbstrait ? $module->manifeste() : null;
                    if (null !== $manifeste && [] !== $manifeste->vocabulaire) {
                        $propositions[$module->id()] = $manifeste->vocabulaire;
                    }
                }
            } catch (\Throwable) {
                $propositions = [];
            }
        }
        $choix = [];
        if ($this->config->estInstallee() && '' !== $this->config->chaine('db.dsn')) {
            try {
                $parametres = $this->conteneur->get(ParametreDepot::class);
                foreach (array_keys(Vocabulaire::TERMES) as $terme) {
                    [$formes, $erreurs] = Vocabulaire::validerFormes($parametres->lire(Vocabulaire::PARAMETRE_PREFIXE.$terme));
                    if ([] === $erreurs) {
                        $choix[$terme] = $formes;
                    }
                }
            } catch (\PDOException) {
                $choix = [];
            }
        }

        return Vocabulaire::resoudre($propositions, $choix);
    }

    /** Portail non installé : toute page mène à l'assistant (ACCEPTANCE_TESTS 2.1). */
    private function versInstallation(Request $requete): Response
    {
        if ($requete->attendJson()) {
            return Response::json(['erreur' => ['code' => 'non_installe', 'message' => 'Portail non installé.']], 503);
        }

        return Response::redirection('/install', 302)->avecEntete('Cache-Control', 'no-store');
    }

    /**
     * Chemin d'une requête tel qu'il peut figurer dans un log : les jetons portés
     * par le chemin (cron, lien « Mot de passe oublié ») sont masqués. Un lien de
     * réinitialisation non consommé reste utilisable : il ne doit jamais être loggé
     * (ACCEPTANCE_TESTS 4.11, CORE-43).
     */
    public static function cheminSansSecret(string $chemin): string
    {
        return (string) preg_replace('#^/(cron|mot-de-passe/nouveau)/.+#', '/$1/***', $chemin);
    }

    private function reponseErreur(Request $requete, \Throwable $e): Response
    {
        $statut = $e instanceof HttpException ? $e->statut() : 500;
        $entetes = $e instanceof HttpException ? $e->entetes() : [];
        $env = $this->config->environnement();

        if ($statut >= 500) {
            $this->logger()->error('Erreur {statut} sur {methode} {chemin} : {message}', [
                'statut' => $statut,
                'methode' => $requete->methode(),
                'chemin' => self::cheminSansSecret($requete->chemin()),
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);
        }

        $detail = $env->afficheTraces() ? [
            'classe' => $e::class,
            'message' => $e->getMessage(),
            'fichier' => $e->getFile().':'.$e->getLine(),
            'trace' => $e->getTraceAsString(),
        ] : null;

        $simulateurApi = str_starts_with($requete->chemin(), '/cloud/api/v1/simulator/');
        if ($simulateurApi) {
            $code = match ($statut) {
                401 => 'UNAUTHENTICATED',
                403, 404 => 'ACCESS_DENIED',
                409 => 'CONFLICT',
                400, 413, 415, 422 => 'INVALID_INPUT',
                429 => 'UNAVAILABLE',
                default => $statut >= 500 ? 'INTERNAL' : 'UNAVAILABLE',
            };
            // Une route privée du simulateur ne révèle ni l'existence de la session ni les détails internes.
            if (403 === $statut) {
                $statut = 404;
            }
            $reponse = Response::json(['errorSchemaVersion' => 1, 'code' => $code], $statut)
                ->avecEntete('Cache-Control', 'private, no-store')
                ->avecEntete('Pragma', 'no-cache')
                ->avecEntete('X-Content-Type-Options', 'nosniff');
        } elseif ($requete->attendJson()) {
            $corps = ['erreur' => ['code' => (string) $statut, 'message' => $this->messageErreur($statut)]];
            if (null !== $detail) {
                $corps['erreur']['detail'] = $detail;
            }
            $reponse = Response::json($corps, $statut);
        } else {
            try {
                $vues = $this->conteneur->get(Vues::class);
                $reponse = $vues->reponse('erreur/generique.html.twig', [
                    'statut' => $statut,
                    'titre' => $this->messageErreur($statut),
                    'texte' => $this->messageErreur($statut, 'texte'),
                    'detail' => $detail,
                    'id_requete' => $this->idRequete,
                ], $requete, $statut);
            } catch (\Throwable $erreurRendu) {
                $this->logger()->critical('Impossible de rendre la page d\'erreur : {message}', ['message' => $erreurRendu->getMessage(), 'exception' => $erreurRendu]);
                $reponse = Response::texte(sprintf("Erreur %d\n", $statut), $statut);
            }
        }
        foreach ($entetes as $nom => $valeur) {
            $reponse->avecEntete($nom, $valeur);
        }

        return $reponse;
    }

    private function messageErreur(int $statut, string $partie = 'titre'): string
    {
        $traducteur = $this->conteneur->get(Traducteur::class);
        $cle = 'core.erreur.'.$statut.'.'.$partie;

        return $traducteur->existe($cle) ? $traducteur->t($cle) : $traducteur->t('core.erreur.generique.'.$partie);
    }

    private function logger(): LoggerInterface
    {
        if ($this->conteneur->a(LoggerInterface::class)) {
            return $this->conteneur->get(LoggerInterface::class);
        }

        return new FichierLogger($this->racine.'/var/logs', $this->config->secrets());
    }
}
