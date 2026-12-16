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
        return [
            ['libelle' => 'cloud.navigation.vue_ensemble', 'route' => 'cloud.accueil', 'permission' => Permissions::ACCEDER, 'ordre' => 70],
            ['libelle' => 'cloud.navigation.simulateur', 'route' => 'cloud.simulateur.web', 'permission' => Permissions::ACCEDER, 'ordre' => 71],
            ['libelle' => 'cloud.navigation.autoradio', 'route' => 'cloud.autoradio', 'permission' => Permissions::ACCEDER, 'ordre' => 72],
            ['libelle' => 'cloud.navigation.parametres', 'route' => 'cloud.parametres', 'permission' => Permissions::ACCEDER, 'ordre' => 73],
            ['libelle' => 'cloud.navigation.entretien', 'route' => 'cloud.entretien', 'permission' => Permissions::ACCEDER, 'ordre' => 74],
            ['libelle' => 'cloud.navigation.van', 'route' => 'cloud.van', 'permission' => Permissions::ACCEDER, 'ordre' => 75],
        ];
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->get('/cloud', [CloudController::class, 'accueil'], ['nom' => 'cloud.accueil', 'permission' => Permissions::ACCEDER]);
        $routes->get('/cloud/packs', [CloudController::class, 'packs'], ['nom' => 'cloud.packs', 'permission' => Permissions::ACCEDER]);
        $routes->get('/cloud/packs/{id:[0-9a-f-]{36}}', [CloudController::class, 'archivePack'], ['nom' => 'cloud.packs.archive', 'permission' => Permissions::ACCEDER]);
        $routes->post('/cloud/packs', [CloudController::class, 'televerserPack'], ['nom' => 'cloud.packs.televerser', 'permission' => Permissions::PACKS_GERER]);
        $routes->get('/cloud/simulateur', [CloudController::class, 'simulateurWeb'], ['nom' => 'cloud.simulateur.web', 'permission' => Permissions::ACCEDER]);
        $routes->get('/cloud/autoradio', [CloudController::class, 'modeAutoradio'], ['nom' => 'cloud.autoradio', 'permission' => Permissions::ACCEDER]);
        $routes->get('/cloud/api/v1/clock', [CloudController::class, 'horloge'], ['nom' => 'cloud.horloge', 'permission' => Permissions::ACCEDER]);
        $routes->get('/cloud/parametres', [CloudController::class, 'parametres'], ['nom' => 'cloud.parametres', 'permission' => Permissions::ACCEDER]);
        $routes->get('/cloud/entretien', [CloudController::class, 'entretien'], ['nom' => 'cloud.entretien', 'permission' => Permissions::ACCEDER]);
        $routes->get('/cloud/van', [CloudController::class, 'referentielVan'], ['nom' => 'cloud.van', 'permission' => Permissions::ACCEDER]);
        $routes->post('/cloud/api/v1/simulator/sessions', [CloudController::class, 'creerSession'], ['nom' => 'cloud.simulateur.creer', 'permission' => Permissions::ACCEDER]);
        $routes->get('/cloud/api/v1/simulator/sessions/{sessionId:sim_[A-Za-z0-9_-]{20,64}}/state', [CloudController::class, 'etat'], ['nom' => 'cloud.simulateur.etat', 'permission' => Permissions::ACCEDER]);
        $routes->post('/cloud/api/v1/simulator/sessions/{sessionId:sim_[A-Za-z0-9_-]{20,64}}/commands', [CloudController::class, 'commande'], ['nom' => 'cloud.simulateur.commande', 'permission' => Permissions::ACCEDER]);
        $routes->get('/cloud/simulateur/{sessionId:sim_[A-Za-z0-9_-]{20,64}}/controle', [CloudController::class, 'controle'], ['nom' => 'cloud.simulateur.controle', 'permission' => Permissions::ACCEDER]);
        $routes->get('/cloud/simulateur/{sessionId:sim_[A-Za-z0-9_-]{20,64}}/autoradio', [CloudController::class, 'autoradio'], ['nom' => 'cloud.simulateur.autoradio', 'permission' => Permissions::ACCEDER]);
    }
}
