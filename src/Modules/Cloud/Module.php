<?php

declare(strict_types=1);

namespace Blobora\Modules\Cloud;

use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Modules\Cloud\Http\CloudController;

/** Module d'accueil de Blobora Auto Cloud (spécification CLD-02). */
final class Module extends ModuleAbstrait
{
    public const ID = 'cloud';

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
        return ['libelle' => 'cloud.navigation.cloud', 'libelle_court' => 'cloud.navigation.court', 'ordre' => 70, 'route' => 'cloud.accueil'];
    }

    public function menu(): array
    {
        return [['libelle' => 'cloud.navigation.cloud', 'route' => 'cloud.accueil', 'permission' => Permissions::ACCEDER, 'ordre' => 70]];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->get('/cloud', [CloudController::class, 'accueil'], ['nom' => 'cloud.accueil', 'permission' => Permissions::ACCEDER]);
    }
}
