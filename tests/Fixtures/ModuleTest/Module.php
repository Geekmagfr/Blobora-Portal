<?php

declare(strict_types=1);

namespace Blobora\Tests\Fixtures\ModuleTest;

use Blobora\Core\Domain\Identite\FormatGroupes;
use Blobora\Core\Domain\Identite\ProfilApplication;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Core\Kernel\Module\WidgetInterface;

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

    /** Profils d'application connectée (CORE-53, ADR 0049) : un valable, deux ignorés car mal déclarés. */
    public function profilsApplications(): array
    {
        return [
            new ProfilApplication('essai.wiki', 'Wiki d\'essai', 'Un wiki d\'essai, relié au portail.', '/oidc/callback', ['openid', 'profile', 'email', 'groups'], FormatGroupes::Noms,
                configuration: "OIDC_ISSUER={emetteur}\nOIDC_CLIENT_ID={client_id}\nOIDC_CLIENT_SECRET={secret}\nAPP_URL={application}\nOIDC_ADDITIONAL_SCOPES={portees_sans_openid}"),
            new ProfilApplication('autre.wiki', 'Usurpé', 'Code d\'un autre module', '/oidc/callback', ['openid']),
            new ProfilApplication('essai.sans_openid', 'Sans openid', 'Portées invalides', '/oidc/callback', ['profile']),
        ];
    }

    public function permissions(): array
    {
        return ['essai.creer' => 'Créer un essai', 'essai.voir' => 'Voir un essai'];
    }

    public function matrice(): array
    {
        return ['lecteur' => ['essai.voir'], 'contributeur' => ['essai.voir', 'essai.creer']];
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
