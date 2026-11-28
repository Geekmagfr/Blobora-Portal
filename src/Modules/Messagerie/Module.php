<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Messagerie;

use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Module\ModuleAbstrait;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Service\EvenementsDiffuses;
use PortailAsso\Modules\Messagerie\Accueil\AFaireMessagerie;
use PortailAsso\Modules\Messagerie\Accueil\TuileMessagerie;
use PortailAsso\Modules\Messagerie\Http\MessagerieController;
use PortailAsso\Modules\Messagerie\Service\ReglagesMessagerie;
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
        return '1.2.0';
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
        // Talk s'affiche dans le portail (ADR 0028) ; ses réglages vont en Administration.
        return ['libelle' => 'messagerie.navigation.messagerie', 'icone' => '💬', 'ordre' => 60, 'barre' => 30, 'route' => 'messagerie.ouvrir'];
    }

    public function menu(): array
    {
        return [
            ['libelle' => 'messagerie.navigation.messagerie', 'route' => 'messagerie.ouvrir', 'permission' => Permissions::ACCEDER, 'ordre' => 60],
            ['libelle' => 'messagerie.navigation.reglages', 'route' => 'messagerie.reglages', 'permission' => Permissions::CONFIGURER, 'ordre' => 61,
                'section' => 'administration', 'icone' => '💬', 'resume' => 'messagerie.navigation.reglages_resume', 'prefixe' => '/admin/messagerie'],
        ];
    }

    public function tuiles(Container $conteneur): array
    {
        return [new TuileMessagerie($conteneur->get(ReglagesMessagerie::class), $conteneur->get(EvenementsDiffuses::class), $conteneur->get(ModuleRegistry::class))];
    }

    public function aFaire(Container $conteneur): array
    {
        return [new AFaireMessagerie($conteneur->get(EvenementsDiffuses::class))];
    }

    public function actionsRapides(): array
    {
        return [['libelle' => 'messagerie.actions_rapides.ouvrir', 'route' => 'messagerie.ouvrir', 'icone' => '💬', 'ordre' => 60]];
    }

    public function routes(RouteCollection $routes): void
    {
        $configurer = ['permission' => Permissions::CONFIGURER];
        $routes->get('/messagerie', [MessagerieController::class, 'ouvrir'], ['nom' => 'messagerie.ouvrir', 'permission' => Permissions::ACCEDER]);
        $routes->get('/admin/messagerie', [MessagerieController::class, 'reglages'], ['nom' => 'messagerie.reglages'] + $configurer);
        $routes->post('/admin/messagerie/affichage', [MessagerieController::class, 'affichage'], ['nom' => 'messagerie.reglages.affichage'] + $configurer);
        $routes->post('/admin/messagerie/affichage/verifier', [MessagerieController::class, 'verifierAffichage'], ['nom' => 'messagerie.reglages.affichage_verifier'] + $configurer);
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
