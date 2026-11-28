<?php

declare(strict_types=1);

namespace Rustine\Parrainage;

use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Rustine\Parrainage\Http\Accueil;

/** Module tiers d'exemple (tests de la phase 43) : rangé dans extensions/parrainage/. */
final class Module extends ModuleAbstrait
{
    public const VOIR = 'parrainage.voir';

    public function routes(RouteCollection $routes): void
    {
        $routes->get('/parrainage', [Accueil::class, 'afficher'], ['nom' => 'parrainage.accueil', 'permission' => self::VOIR]);
    }

    public function permissions(): array
    {
        return [self::VOIR => 'parrainage.permissions.voir'];
    }

    public function matrice(): array
    {
        return ['gestionnaire' => [self::VOIR], 'admin' => [self::VOIR]];
    }

    public function espace(): array
    {
        return ['libelle' => 'parrainage.module.nom', 'ordre' => 90, 'route' => 'parrainage.accueil'];
    }
}
