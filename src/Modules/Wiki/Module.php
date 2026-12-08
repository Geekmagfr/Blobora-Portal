<?php

declare(strict_types=1);

namespace Blobora\Modules\Wiki;

use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Modules\Wiki\Accueil\TuileWiki;
use Blobora\Modules\Wiki\Http\WikiController;
use Blobora\Modules\Wiki\Service\ReglagesWiki;

/**
 * Module Wiki (modules/wiki/SPECIFICATION.md) : relie le portail à un wiki
 * BookStack, affiché dans le portail comme Talk (ADR 0028). BookStack reste une
 * application séparée : le module ne passe que par son API REST, et la
 * connexion par le compte du portail relève du noyau (§17.1, ADR 0049).
 */
final class Module extends ModuleAbstrait
{
    public const ID = 'wiki';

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
        return ['libelle' => 'wiki.navigation.wiki', 'ordre' => 65, 'route' => 'wiki.ouvrir'];
    }

    public function menu(): array
    {
        return [
            ['libelle' => 'wiki.navigation.wiki', 'route' => 'wiki.ouvrir', 'permission' => Permissions::ACCEDER, 'ordre' => 65],
            ['libelle' => 'wiki.navigation.reglages', 'route' => 'wiki.reglages', 'permission' => Permissions::CONFIGURER, 'ordre' => 66,
                'section' => 'administration', 'resume' => 'wiki.navigation.reglages_resume', 'prefixe' => '/admin/wiki'],
        ];
    }

    public function tuiles(Container $conteneur): array
    {
        return [new TuileWiki($conteneur->get(ReglagesWiki::class))];
    }

    public function actionsRapides(): array
    {
        return [['libelle' => 'wiki.actions_rapides.ouvrir', 'route' => 'wiki.ouvrir', 'ordre' => 65]];
    }

    public function routes(RouteCollection $routes): void
    {
        $configurer = ['permission' => Permissions::CONFIGURER];
        $routes->get('/wiki', [WikiController::class, 'ouvrir'], ['nom' => 'wiki.ouvrir', 'permission' => Permissions::ACCEDER]);
        $routes->get('/admin/wiki', [WikiController::class, 'reglages'], ['nom' => 'wiki.reglages'] + $configurer);
        $routes->post('/admin/wiki', [WikiController::class, 'enregistrer'], ['nom' => 'wiki.reglages.enregistrer'] + $configurer);
        $routes->post('/admin/wiki/essai', [WikiController::class, 'essayer'], ['nom' => 'wiki.reglages.essai'] + $configurer);
    }
}
