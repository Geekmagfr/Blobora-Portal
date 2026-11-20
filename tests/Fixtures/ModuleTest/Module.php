<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Fixtures\ModuleTest;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Module\ModuleAbstrait;
use PortailAsso\Core\Kernel\Module\WidgetInterface;

/** Module factice : prouve que le noyau enregistre les routes des seuls modules actifs. */
final class Module extends ModuleAbstrait
{
    public function id(): string
    {
        return 'essai';
    }

    public function libelle(): string
    {
        return 'Module d\'essai';
    }

    public function version(): string
    {
        return '1.2.0';
    }

    public function routes(RouteCollection $routes): void
    {
        $routes->get('/essai/{code}', static fn (Request $r, string $code): Response => Response::texte('essai '.$code), ['nom' => 'essai.voir', 'public' => true]);
        $routes->post('/essai', static fn (Request $r): Response => Response::texte('cree', 201), ['nom' => 'essai.creer', 'permission' => 'essai.creer']);
    }

    public function permissions(): array
    {
        return ['essai.creer' => 'Créer un essai', 'essai.voir' => 'Voir un essai'];
    }

    public function matrice(): array
    {
        return ['lecteur' => ['essai.voir'], 'benevole' => ['essai.voir', 'essai.creer']];
    }

    public function menu(): array
    {
        return [['libelle' => 'Essais', 'route' => 'essai.voir', 'ordre' => 20]];
    }

    public function widgets(Container $conteneur): array
    {
        return [new class implements WidgetInterface {
            public function id(): string
            {
                return 'essai.compteur';
            }

            public function titre(): string
            {
                return 'essai.compteur';
            }

            public function gabarit(): string
            {
                return '@essai/compteur.html.twig';
            }

            public function permission(): string
            {
                return 'essai.voir';
            }

            public function ordre(): int
            {
                return 10;
            }

            public function donnees(Utilisateur $utilisateur): array
            {
                return ['valeur' => 42];
            }
        }];
    }
}
