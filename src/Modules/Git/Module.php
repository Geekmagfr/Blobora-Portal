<?php

declare(strict_types=1);

namespace Blobora\Modules\Git;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Modules\Git\Http\GitController;
use Blobora\Modules\Git\Infrastructure\ConfigurationGit;
use Blobora\Modules\Git\Infrastructure\DepotAutorise;
use Blobora\Modules\Git\Infrastructure\ExecuteurGit;
use Blobora\Modules\Git\Infrastructure\VerrouDepot;
use Blobora\Modules\Git\Service\AccesGit;
use Blobora\Modules\Git\Service\ConsultationGit;

/**
 * Gestion Git — GIT-01, première version strictement en lecture seule.
 *
 * Le module est réservé aux environnements hors production par son manifeste.
 * Le noyau applique cette restriction avant d'enregistrer ses routes et services.
 */
final class Module extends ModuleAbstrait
{
    public function permissions(): array
    {
        return Permissions::toutes();
    }

    public function matrice(): array
    {
        return Permissions::matrice();
    }

    public function espace(): array
    {
        return ['libelle' => 'git.navigation.espace', 'libelle_court' => 'git.navigation.court', 'ordre' => 90, 'route' => 'git.liste'];
    }

    public function menu(): array
    {
        return [
            ['libelle' => 'git.navigation.depots', 'route' => 'git.liste', 'permission' => Permissions::CONSULTER, 'ordre' => 10],
            ['libelle' => 'git.navigation.diagnostic', 'route' => 'git.diagnostic', 'permission' => Permissions::DIAGNOSTIQUER, 'ordre' => 20],
        ];
    }

    public function routes(RouteCollection $routes): void
    {
        $consulter = ['permission' => Permissions::CONSULTER];
        $routes->get('/git', [GitController::class, 'liste'], ['nom' => 'git.liste'] + $consulter);
        $routes->get('/git/depots/{depot:'.GitController::MOTIF_DEPOT.'}', [GitController::class, 'depot'], ['nom' => 'git.depot'] + $consulter);
        $routes->get('/git/diagnostic', [GitController::class, 'diagnostic'], ['nom' => 'git.diagnostic', 'permission' => Permissions::DIAGNOSTIQUER]);
    }

    public function services(Container $conteneur): void
    {
        $conteneur->definir(ConfigurationGit::class, static fn (Container $c): ConfigurationGit => ConfigurationGit::charger());
        $conteneur->definir(DepotAutorise::class, static fn (Container $c): DepotAutorise => new DepotAutorise($c->get(ConfigurationGit::class)));
        $conteneur->definir(ExecuteurGit::class, static fn (Container $c): ExecuteurGit => new ExecuteurGit($c->get(ConfigurationGit::class)));
        $conteneur->definir(ConsultationGit::class, static fn (Container $c): ConsultationGit => new ConsultationGit(
            $c->get(ConfigurationGit::class),
            $c->get(DepotAutorise::class),
            $c->get(ExecuteurGit::class),
        ));
        // Verrous hors du dépôt et de la racine Web (spécification §5).
        $conteneur->definir(VerrouDepot::class, static fn (Container $c): VerrouDepot => new VerrouDepot($c->get(Kernel::class)->racine().'/var/git/verrous'));
        // La configuration n'est lue qu'à la première consultation : une configuration absente
        // ou invalide n'empêche pas d'afficher la page, qui le signale.
        $conteneur->definir(AccesGit::class, static fn (Container $c): AccesGit => new AccesGit(
            $c->get(Policy::class),
            static fn (): ConsultationGit => $c->get(ConsultationGit::class),
            $c->get(VerrouDepot::class),
            $c->get(Connexion::class),
            $c->get(JournalWriter::class),
            $c->get(GardeEnvironnement::class)->environnement()->value,
        ));
    }
}
