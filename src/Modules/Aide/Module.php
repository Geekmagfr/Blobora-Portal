<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Aide;

use PortailAsso\Core\Domain\Aide\FournisseurAideInterface;
use PortailAsso\Core\Domain\Aide\SourcesAide;
use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Module\ModuleAbstrait;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Modules\Aide\Console\CommandeCompiler;
use PortailAsso\Modules\Aide\Console\CommandeVerifier;
use PortailAsso\Modules\Aide\Http\AideController;
use PortailAsso\Modules\Aide\Service\CatalogueAide;
use PortailAsso\Modules\Aide\Service\Compilateur;
use PortailAsso\Modules\Aide\Service\FournisseurAide;
use Psr\Log\LoggerInterface;

/**
 * Module Aide (modules/aide/SPECIFICATION.md, ADR 0035) : centre d'aide et
 * bouton Aide de chaque écran. Le module est un moteur : le contenu vient du
 * noyau (src/Core/Aide) et de chaque module (src/Modules/<Nom>/Aide), et seule
 * l'aide des modules actifs est montrée.
 */
final class Module extends ModuleAbstrait
{
    public const ID = 'aide';

    public function id(): string
    {
        return self::ID;
    }

    public function libelle(): string
    {
        return 'aide.module.nom';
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

    public function services(Container $conteneur): void
    {
        $conteneur->definir(CatalogueAide::class, static fn (Container $c): CatalogueAide => new CatalogueAide(
            $c->get(SourcesAide::class),
            $c->get(Compilateur::class),
            $c->get(Traducteur::class)->langue(),
            $c->get(Kernel::class)->racine().'/var/cache/aide',
            $c->get(LoggerInterface::class),
        ));
        $conteneur->definir(FournisseurAideInterface::class, static fn (Container $c): FournisseurAideInterface => $c->get(FournisseurAide::class));
    }

    public function routes(RouteCollection $routes): void
    {
        $consulter = ['permission' => Permissions::CONSULTER];
        $composant = '{composant:[a-z][a-z0-9_]{1,29}}';
        $nom = '[a-z0-9][a-z0-9-]{0,59}';
        // Panneau et images d'abord : « panneau » et « images » ne sont pas des composants.
        $routes->get('/aide/panneau', [AideController::class, 'panneau'], ['nom' => 'aide.panneau'] + $consulter);
        $routes->get('/aide/images/'.$composant.'/{fichier:[a-z0-9][a-z0-9._-]{0,80}\.(?:webp|png|jpe?g)}', [AideController::class, 'image'], ['nom' => 'aide.image'] + $consulter);
        $routes->get('/aide', [AideController::class, 'index'], ['nom' => 'aide.index'] + $consulter);
        $routes->get('/aide/'.$composant, [AideController::class, 'composant'], ['nom' => 'aide.composant'] + $consulter);
        $routes->get('/aide/'.$composant.'/{article:'.$nom.'}', [AideController::class, 'articleRacine'], ['nom' => 'aide.article_racine'] + $consulter);
        $routes->get('/aide/'.$composant.'/{rubrique:'.$nom.'}/{article:'.$nom.'}', [AideController::class, 'article'], ['nom' => 'aide.article'] + $consulter);
    }

    public function commandes(Container $conteneur): array
    {
        return [$conteneur->get(CommandeCompiler::class), $conteneur->get(CommandeVerifier::class)];
    }
}
