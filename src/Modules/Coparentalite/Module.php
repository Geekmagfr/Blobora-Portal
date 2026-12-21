<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite;

use Blobora\Core\Domain\Enfant\HebergementEnfantsInterface;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Modules\Coparentalite\Http\PlanningController;
use Blobora\Modules\Coparentalite\Service\HebergementCoparentalite;

/** Planning de résidence et compteurs de garde pour les enfants rattachés. */
final class Module extends ModuleAbstrait
{
    public const ID = 'coparentalite';

    public function services(Container $conteneur): void
    {
        $conteneur->definir(HebergementEnfantsInterface::class, static fn (Container $c): HebergementEnfantsInterface => $c->get(HebergementCoparentalite::class));
    }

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
        return ['libelle' => 'coparentalite.navigation.titre', 'libelle_court' => 'coparentalite.navigation.court', 'ordre' => 31, 'route' => 'coparentalite.accueil'];
    }

    public function menu(): array
    {
        return [['libelle' => 'coparentalite.navigation.plannings', 'route' => 'coparentalite.accueil', 'permission' => Permissions::CONSULTER, 'ordre' => 31]];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->get('/coparentalite', [PlanningController::class, 'liste'], ['nom' => 'coparentalite.accueil', 'permission' => Permissions::CONSULTER]);
        $fiche = '/coparentalite/enfants/{id:\\d+}';
        $routes->get($fiche, [PlanningController::class, 'enfant'], ['nom' => 'coparentalite.enfant', 'permission' => Permissions::CONSULTER]);
        $routes->post($fiche, [PlanningController::class, 'enregistrer'], ['nom' => 'coparentalite.enregistrer', 'permission' => Permissions::CREER]);
    }
}
