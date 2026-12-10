<?php

declare(strict_types=1);

namespace Blobora\Modules\Wiki;

use Blobora\Core\Domain\Identite\FormatGroupes;
use Blobora\Core\Domain\Identite\ProfilApplication;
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

    /** Profil d'application connectée de BookStack (ADR 0049). */
    public const PROFIL_BOOKSTACK = 'wiki.bookstack';

    /**
     * Configuration de BookStack (.env) remplie par le noyau, montrée une seule fois avec le secret.
     * BookStack ajoute lui-même « openid profile email » ; il attend les groupes en liste de noms
     * et ne gère pas la déconnexion back-channel.
     */
    private const CONFIGURATION_BOOKSTACK = <<<'ENV'
        AUTH_METHOD=oidc
        AUTH_AUTO_INITIATE=true
        OIDC_NAME="Portail"
        OIDC_DISPLAY_NAME_CLAIMS=name
        OIDC_CLIENT_ID={client_id}
        OIDC_CLIENT_SECRET={secret}
        OIDC_ISSUER={emetteur}
        OIDC_ISSUER_DISCOVER=true
        OIDC_ADDITIONAL_SCOPES=groups
        OIDC_USER_TO_GROUPS=true
        OIDC_GROUPS_CLAIM=groups
        OIDC_REMOVE_FROM_GROUPS=true
        OIDC_END_SESSION_ENDPOINT=false
        ALLOWED_IFRAME_HOSTS="{portail}"
        ENV;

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

    public function profilsApplications(): array
    {
        return [new ProfilApplication(
            code: self::PROFIL_BOOKSTACK,
            libelle: 'wiki.profil.nom',
            description: 'wiki.profil.description',
            cheminRetour: '/oidc/callback',
            portees: ['openid', 'profile', 'email', 'groups'],
            formatGroupes: FormatGroupes::Noms,
            cheminDeconnexion: null,
            configuration: self::CONFIGURATION_BOOKSTACK,
        )];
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
