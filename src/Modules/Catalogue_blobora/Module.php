<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora;

use Blobora\Core\Infrastructure\Http\ClientHttpInterface;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Infrastructure\Securite\Chiffreur;
use Blobora\Core\Kernel\Config;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Core\Service\RevueBlobora;
use Blobora\Core\Service\VerificationVersions;
use Blobora\Modules\Catalogue_blobora\Accueil\AFaireCatalogue;
use Blobora\Modules\Catalogue_blobora\Http\CatalogueController;
use Blobora\Modules\Catalogue_blobora\Infrastructure\CoffreCles;
use Blobora\Modules\Catalogue_blobora\Infrastructure\DepotGithub;
use Blobora\Modules\Catalogue_blobora\Infrastructure\OperationDepot;
use Blobora\Modules\Catalogue_blobora\Infrastructure\TransportSftp;
use Blobora\Modules\Catalogue_blobora\Infrastructure\TransportSftpEnregistre;
use Blobora\Modules\Catalogue_blobora\Infrastructure\TransportSftpInterface;
use Blobora\Modules\Catalogue_blobora\Service\LectureCatalogue;
use Blobora\Modules\Catalogue_blobora\Service\PublicationCatalogue;
use Blobora\Modules\Catalogue_blobora\Service\ReglagesCatalogue;
use Blobora\Modules\Catalogue_blobora\Taches\RenouvellementCatalogue;

/**
 * Gestion du catalogue (docs/specifications/catalogue-blobora.md, ADR 0045 à 0047) : outil du
 * mainteneur pour publier et renouveler le catalogue officiel depuis un portail hors production.
 * Réservé aux environnements d'essai (`environnements` du manifeste) et non distribué
 * (`distribue: false`) : il n'existe que dans une installation par Git.
 */
final class Module extends ModuleAbstrait
{
    public const ID = 'catalogue_blobora';

    public function permissions(): array
    {
        return Permissions::toutes();
    }

    public function matrice(): array
    {
        return Permissions::matrice();
    }

    public function menu(): array
    {
        return [
            ['libelle' => 'catalogue_blobora.navigation.catalogue', 'route' => 'catalogue_blobora.tableau', 'permission' => Permissions::CONSULTER, 'ordre' => 90,
                'section' => 'administration', 'resume' => 'catalogue_blobora.navigation.resume', 'prefixe' => '/admin/catalogue'],
        ];
    }

    public function services(Container $conteneur): void
    {
        $racine = static fn (Container $c): string => $c->get(Kernel::class)->racine();
        $conteneur->definir(CoffreCles::class, static fn (Container $c): CoffreCles => new CoffreCles(
            $racine($c).'/var/cles/catalogue_blobora',
            $c->get(Chiffreur::class),
            $c->get(VerificationVersions::class)->clePublique(),
            $c->get(RevueBlobora::class)->cle(),
        ));
        // Jamais de dépôt réel pendant les tests : trace dans var/sftp-sortant.jsonl, copies dans var/sftp-simule/.
        $conteneur->definir(TransportSftpInterface::class, static fn (Container $c): TransportSftpInterface => Environnement::Test === $c->get(Config::class)->environnement()
            ? new TransportSftpEnregistre($racine($c).'/var/sftp-sortant.jsonl', $racine($c).'/var/sftp-simule')
            : new TransportSftp($c->get(CoffreCles::class)));
        $conteneur->definir(DepotGithub::class, static fn (Container $c): DepotGithub => new DepotGithub($c->get(ClientHttpInterface::class)));
        $conteneur->definir(LectureCatalogue::class, static fn (Container $c): LectureCatalogue => new LectureCatalogue(
            $c->get(ClientHttpInterface::class),
            $c->get(VerificationVersions::class),
            $racine($c).'/var/catalogue_blobora/derniere-lecture.json',
        ));
        $conteneur->definir(PublicationCatalogue::class, static fn (Container $c): PublicationCatalogue => new PublicationCatalogue(
            $c->get(OperationDepot::class),
            $c->get(DepotGithub::class),
            $c->get(TransportSftpInterface::class),
            $c->get(CoffreCles::class),
            $c->get(ReglagesCatalogue::class),
            $c->get(LectureCatalogue::class),
            $c->get(GardeEnvironnement::class),
            $c->get(Connexion::class),
            $c->get(JournalWriter::class),
            $c->get(UtilisateurDepot::class),
            $racine($c).'/var/catalogue_blobora',
        ));
        $conteneur->definir(ReglagesCatalogue::class, static fn (Container $c): ReglagesCatalogue => new ReglagesCatalogue($c->get(ParametreDepot::class)));
    }

    public function aFaire(Container $conteneur): array
    {
        return [new AFaireCatalogue($conteneur->get(LectureCatalogue::class), $conteneur->get(OperationDepot::class))];
    }

    public function taches(Container $conteneur): array
    {
        return [new RenouvellementCatalogue($conteneur->get(LectureCatalogue::class), $conteneur->get(PublicationCatalogue::class))];
    }

    public function routes(RouteCollection $routes): void
    {
        $consulter = ['permission' => Permissions::CONSULTER];
        $publier = ['permission' => Permissions::PUBLIER];
        $cles = ['permission' => Permissions::CLES];
        $c = CatalogueController::class;
        $routes->get('/admin/catalogue', [$c, 'tableau'], ['nom' => 'catalogue_blobora.tableau'] + $consulter);
        $routes->post('/admin/catalogue/actualiser', [$c, 'actualiser'], ['nom' => 'catalogue_blobora.actualiser'] + $consulter);
        $routes->get('/admin/catalogue/publier', [$c, 'formulairePublication'], ['nom' => 'catalogue_blobora.publier'] + $publier);
        $routes->post('/admin/catalogue/publier', [$c, 'preparer'], ['nom' => 'catalogue_blobora.preparer'] + $publier);
        $routes->post('/admin/catalogue/renouveler', [$c, 'renouveler'], ['nom' => 'catalogue_blobora.renouveler'] + $publier);
        $routes->get('/admin/catalogue/operations/{uuid:[0-9a-f-]+}', [$c, 'operation'], ['nom' => 'catalogue_blobora.operation'] + $consulter);
        $routes->post('/admin/catalogue/operations/{uuid:[0-9a-f-]+}/poursuivre', [$c, 'poursuivre'], ['nom' => 'catalogue_blobora.poursuivre'] + $publier);
        $routes->post('/admin/catalogue/operations/{uuid:[0-9a-f-]+}/abandonner', [$c, 'abandonner'], ['nom' => 'catalogue_blobora.abandonner'] + $publier);
        $routes->get('/admin/catalogue/operations/{uuid:[0-9a-f-]+}/fichiers/{nom:[A-Za-z0-9_.-]+}', [$c, 'fichier'], ['nom' => 'catalogue_blobora.fichier'] + $publier);
        $routes->get('/admin/catalogue/reglages', [$c, 'reglages'], ['nom' => 'catalogue_blobora.reglages'] + $cles);
        $routes->post('/admin/catalogue/reglages', [$c, 'enregistrerReglages'], ['nom' => 'catalogue_blobora.reglages.enregistrer'] + $cles);
        $routes->post('/admin/catalogue/reglages/secrets', [$c, 'enregistrerSecrets'], ['nom' => 'catalogue_blobora.reglages.secrets'] + $cles);
        $routes->post('/admin/catalogue/reglages/oublier/{element:[a-z_]+}', [$c, 'oublier'], ['nom' => 'catalogue_blobora.reglages.oublier'] + $cles);
        $routes->post('/admin/catalogue/reglages/ssh/generer', [$c, 'genererCleSsh'], ['nom' => 'catalogue_blobora.ssh.generer'] + $cles);
        $routes->post('/admin/catalogue/reglages/ssh/telecharger', [$c, 'telechargerCleSsh'], ['nom' => 'catalogue_blobora.ssh.telecharger'] + $cles);
        $routes->post('/admin/catalogue/reglages/ssh/tester', [$c, 'testerConnexion'], ['nom' => 'catalogue_blobora.ssh.tester'] + $cles);
        $routes->post('/admin/catalogue/cles/{element:[a-z_]+}/telecharger', [$c, 'telechargerCle'], ['nom' => 'catalogue_blobora.cles.telecharger'] + $cles);
    }
}
