<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Module\ModuleAbstrait;
use PortailAsso\Modules\Stock\Http\LieuxController;
use PortailAsso\Modules\Stock\Http\ReferentielsController;
use PortailAsso\Modules\Stock\Infrastructure\ReferencesListesStock;

/**
 * Module Stock : vélos, accessoires, pièces, prêts, interventions, atelier
 * (SPECIFICATION.md §4–§6, §9–§14). Phase 5 : référentiels.
 */
final class Module extends ModuleAbstrait
{
    public const ID = 'stock';

    public function id(): string
    {
        return self::ID;
    }

    public function libelle(): string
    {
        return 'stock.module.nom';
    }

    public function version(): string
    {
        return '0.1.0';
    }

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
            ['libelle' => 'stock.navigation.referentiels', 'route' => 'stock.referentiels', 'permission' => Permissions::REFERENTIELS_GERER, 'ordre' => 50],
        ];
    }

    public function referencesListes(Container $conteneur): array
    {
        return [new ReferencesListesStock($conteneur->get(Connexion::class))];
    }

    public function routes(RouteCollection $routes): void
    {
        $gerer = ['permission' => Permissions::REFERENTIELS_GERER];
        $famille = '/stock/familles/{famille:[a-z][a-z0-9_]{0,19}}';
        $categorie = $famille.'/categories/{id:\d+}';

        $routes->get('/stock/referentiels', [ReferentielsController::class, 'index'], ['nom' => 'stock.referentiels'] + $gerer);
        $routes->get('/stock/familles/nouvelle', [ReferentielsController::class, 'nouvelleFamille'], ['nom' => 'stock.familles.nouvelle'] + $gerer);
        $routes->post('/stock/familles', [ReferentielsController::class, 'creerFamille'], ['nom' => 'stock.familles.creer'] + $gerer);
        $routes->get($famille, [ReferentielsController::class, 'famille'], ['nom' => 'stock.familles.fiche'] + $gerer);
        $routes->post($famille, [ReferentielsController::class, 'modifierFamille'], ['nom' => 'stock.familles.modifier'] + $gerer);
        foreach (['monter', 'descendre', 'desactiver', 'reactiver'] as $action) {
            $routes->post($famille.'/'.$action, [ReferentielsController::class, $action.'Famille'], ['nom' => 'stock.familles.'.$action] + $gerer);
        }
        $routes->post($famille.'/categories', [ReferentielsController::class, 'creerCategorie'], ['nom' => 'stock.categories.creer'] + $gerer);
        $routes->get($categorie, [ReferentielsController::class, 'categorie'], ['nom' => 'stock.categories.fiche'] + $gerer);
        $routes->post($categorie, [ReferentielsController::class, 'modifierCategorie'], ['nom' => 'stock.categories.modifier'] + $gerer);
        foreach (['monter', 'descendre', 'desactiver', 'reactiver', 'supprimer'] as $action) {
            $routes->post($categorie.'/'.$action, [ReferentielsController::class, $action.'Categorie'], ['nom' => 'stock.categories.'.$action] + $gerer);
        }

        $routes->get('/stock/lieux', [LieuxController::class, 'liste'], ['nom' => 'stock.lieux'] + $gerer);
        $routes->get('/stock/lieux/nouveau', [LieuxController::class, 'nouveau'], ['nom' => 'stock.lieux.nouveau'] + $gerer);
        $routes->post('/stock/lieux', [LieuxController::class, 'creer'], ['nom' => 'stock.lieux.creer'] + $gerer);
        $routes->get('/stock/lieux/{id:\d+}', [LieuxController::class, 'fiche'], ['nom' => 'stock.lieux.fiche'] + $gerer);
        $routes->post('/stock/lieux/{id:\d+}', [LieuxController::class, 'modifier'], ['nom' => 'stock.lieux.modifier'] + $gerer);
        foreach (['desactiver', 'reactiver', 'supprimer'] as $action) {
            $routes->post('/stock/lieux/{id:\d+}/'.$action, [LieuxController::class, $action], ['nom' => 'stock.lieux.'.$action] + $gerer);
        }
    }
}
