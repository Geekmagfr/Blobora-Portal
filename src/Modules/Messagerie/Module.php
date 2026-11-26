<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Messagerie;

use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Module\ModuleAbstrait;
use PortailAsso\Modules\Messagerie\Http\MessagerieController;
use PortailAsso\Modules\Messagerie\Talk\DestinationTalk;

/**
 * Module Messagerie (modules/messagerie/SPECIFICATION.md, ADR 0025) : relie le
 * portail à Nextcloud Talk — lien du menu, réglages réunis, notifications des
 * événements des autres modules dans les conversations choisies. La connexion
 * à Nextcloud par le compte du portail relève du noyau (§17.1).
 */
final class Module extends ModuleAbstrait
{
    public const ID = 'messagerie';

    public function id(): string
    {
        return self::ID;
    }

    public function libelle(): string
    {
        return 'messagerie.module.nom';
    }

    public function version(): string
    {
        return '1.0.0';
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
        return [['libelle' => 'messagerie.navigation.messagerie', 'route' => 'messagerie.ouvrir', 'permission' => Permissions::ACCEDER, 'ordre' => 60]];
    }

    public function routes(RouteCollection $routes): void
    {
        $configurer = ['permission' => Permissions::CONFIGURER];
        $routes->get('/messagerie', [MessagerieController::class, 'ouvrir'], ['nom' => 'messagerie.ouvrir', 'permission' => Permissions::ACCEDER]);
        $routes->get('/admin/messagerie', [MessagerieController::class, 'reglages'], ['nom' => 'messagerie.reglages'] + $configurer);
        $routes->post('/admin/messagerie/nextcloud', [MessagerieController::class, 'nextcloud'], ['nom' => 'messagerie.reglages.nextcloud'] + $configurer);
        $routes->post('/admin/messagerie/prefixe', [MessagerieController::class, 'prefixe'], ['nom' => 'messagerie.reglages.prefixe'] + $configurer);
        $routes->post('/admin/messagerie/secret', [MessagerieController::class, 'secret'], ['nom' => 'messagerie.reglages.secret'] + $configurer);
        $routes->post('/admin/messagerie/diffusions', [MessagerieController::class, 'diffusions'], ['nom' => 'messagerie.reglages.diffusions'] + $configurer);
        $routes->post('/admin/messagerie/essai', [MessagerieController::class, 'tester'], ['nom' => 'messagerie.reglages.essai'] + $configurer);
        $routes->post('/admin/messagerie/envois/{id:\d+}/renvoyer', [MessagerieController::class, 'renvoyer'], ['nom' => 'messagerie.reglages.renvoyer'] + $configurer);
    }

    public function destinations(Container $conteneur): array
    {
        return [$conteneur->get(DestinationTalk::class)];
    }
}
