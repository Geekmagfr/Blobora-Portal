<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets;

use Blobora\Core\Http\Middleware\ConsultationPubliqueMiddleware;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Modules\Coffre_jouets\Accueil\AFaireCoffre;
use Blobora\Modules\Coffre_jouets\Accueil\RechercheCoffre;
use Blobora\Modules\Coffre_jouets\Accueil\TuileCoffre;
use Blobora\Modules\Coffre_jouets\Demo\JeuDemoCoffre;
use Blobora\Modules\Coffre_jouets\Domain\CodePublic;
use Blobora\Modules\Coffre_jouets\Http\AccueilController;
use Blobora\Modules\Coffre_jouets\Http\JouetsController;
use Blobora\Modules\Coffre_jouets\Http\MediasController;
use Blobora\Modules\Coffre_jouets\Http\PretsController;
use Blobora\Modules\Coffre_jouets\Http\PublicController;
use Blobora\Modules\Coffre_jouets\Http\ReglagesController;
use Blobora\Modules\Coffre_jouets\Http\TableauController;
use Blobora\Modules\Coffre_jouets\Service\CatalogueCoffre;
use Blobora\Modules\Coffre_jouets\Service\CorbeilleJouets;
use Blobora\Modules\Coffre_jouets\Service\LiensEnfantsCoffre;
use Blobora\Modules\Coffre_jouets\Service\LiensTiersCoffre;
use Blobora\Modules\Coffre_jouets\Service\ReferencesListesCoffre;
use Blobora\Modules\Coffre_jouets\Taches\RappelsPrets;

/**
 * Module Coffre à jouets — « Blobora: Coffre à jouets » (modules/coffre_jouets/SPECIFICATION.md) :
 * gestion de stock familiale des jouets, rangés dans le coffre de chaque enfant du
 * référentiel commun (contrat du noyau EnfantsInterface, ADR 0056) ou dans « Commun ».
 */
final class Module extends ModuleAbstrait
{
    public const ID = 'coffre_jouets';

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
        return ['libelle' => 'coffre_jouets.espace.libelle', 'libelle_court' => 'coffre_jouets.espace.court', 'ordre' => 27, 'route' => 'coffre_jouets.accueil'];
    }

    public function menu(): array
    {
        return [
            ['libelle' => 'coffre_jouets.navigation.accueil', 'route' => 'coffre_jouets.accueil', 'permission' => Permissions::CONSULTER, 'ordre' => 40],
            ['libelle' => 'coffre_jouets.navigation.jouets', 'route' => 'coffre_jouets.jouets', 'permission' => Permissions::CONSULTER, 'ordre' => 41],
            ['libelle' => 'coffre_jouets.navigation.tableau', 'route' => 'coffre_jouets.tableau', 'permission' => Permissions::MONTANTS, 'ordre' => 42],
            ['libelle' => 'coffre_jouets.navigation.prets', 'route' => 'coffre_jouets.prets', 'permission' => Permissions::PRETER, 'ordre' => 43],
            ['libelle' => 'coffre_jouets.navigation.reglages_espace', 'route' => 'coffre_jouets.reglages', 'permission' => Permissions::GERER, 'ordre' => 45],
            ['libelle' => 'coffre_jouets.navigation.reglages', 'route' => 'coffre_jouets.reglages', 'permission' => Permissions::GERER, 'ordre' => 27,
                'section' => 'administration', 'resume' => 'coffre_jouets.navigation.reglages_resume', 'prefixe' => '/admin/coffre-jouets'],
        ];
    }

    public function tuiles(Container $conteneur): array
    {
        return [$conteneur->get(TuileCoffre::class)];
    }

    public function aFaire(Container $conteneur): array
    {
        return [$conteneur->get(AFaireCoffre::class)];
    }

    public function actionsRapides(): array
    {
        return [
            ['libelle' => 'coffre_jouets.actions_rapides.jouet', 'route' => 'coffre_jouets.jouets.nouveau', 'permission' => Permissions::CREER, 'ordre' => 17],
            ['libelle' => 'coffre_jouets.actions_rapides.preter', 'route' => 'coffre_jouets.prets.nouveau', 'permission' => Permissions::PRETER, 'ordre' => 18],
        ];
    }

    public function recherches(Container $conteneur): array
    {
        return [$conteneur->get(RechercheCoffre::class)];
    }

    public function taches(Container $conteneur): array
    {
        return [$conteneur->get(RappelsPrets::class)];
    }

    public function publications(Container $conteneur): array
    {
        return [$conteneur->get(CatalogueCoffre::class)];
    }

    public function corbeilles(Container $conteneur): array
    {
        return [$conteneur->get(CorbeilleJouets::class)];
    }

    public function jeuxDemo(Container $conteneur): array
    {
        return [$conteneur->get(JeuDemoCoffre::class)];
    }

    public function liensTiers(Container $conteneur): array
    {
        return [$conteneur->get(LiensTiersCoffre::class)];
    }

    public function liensEnfants(Container $conteneur): array
    {
        return [$conteneur->get(LiensEnfantsCoffre::class)];
    }

    public function referencesListes(Container $conteneur): array
    {
        return [new ReferencesListesCoffre($conteneur->get(Connexion::class))];
    }

    public function routes(RouteCollection $routes): void
    {
        $voir = ['permission' => Permissions::CONSULTER];
        $creer = ['permission' => Permissions::CREER];
        $modifier = ['permission' => Permissions::MODIFIER];
        $transferer = ['permission' => Permissions::TRANSFERER];
        $sortir = ['permission' => Permissions::SORTIR];
        $gerer = ['permission' => Permissions::GERER];
        $jouet = '/coffre-jouets/jouets/{code:'.CodePublic::MOTIF.'}';

        $routes->get('/coffre-jouets', [AccueilController::class, 'page'], ['nom' => 'coffre_jouets.accueil'] + $voir);

        $routes->get('/coffre-jouets/tableau-de-bord', [TableauController::class, 'page'], ['nom' => 'coffre_jouets.tableau', 'permission' => Permissions::MONTANTS]);
        $routes->get('/coffre-jouets/tableau-de-bord/export', [TableauController::class, 'export'], ['nom' => 'coffre_jouets.tableau.export', 'permission' => Permissions::MONTANTS]);
        $routes->get('/coffre-jouets/jouets', [JouetsController::class, 'liste'], ['nom' => 'coffre_jouets.jouets'] + $voir);
        $routes->get('/coffre-jouets/jouets/export', [JouetsController::class, 'export'], ['nom' => 'coffre_jouets.jouets.export', 'permission' => Permissions::EXPORTER]);
        $routes->get('/coffre-jouets/jouets/nouveau', [JouetsController::class, 'nouveau'], ['nom' => 'coffre_jouets.jouets.nouveau'] + $creer);
        $routes->post('/coffre-jouets/jouets', [JouetsController::class, 'creer'], ['nom' => 'coffre_jouets.jouets.creer'] + $creer);
        $routes->post('/coffre-jouets/transferer', [JouetsController::class, 'transfererSelection'], ['nom' => 'coffre_jouets.jouets.transferer_selection'] + $transferer);
        $routes->get($jouet, [JouetsController::class, 'fiche'], ['nom' => 'coffre_jouets.jouets.fiche'] + $voir);
        $routes->get($jouet.'/modifier', [JouetsController::class, 'edition'], ['nom' => 'coffre_jouets.jouets.edition'] + $modifier);
        $routes->post($jouet, [JouetsController::class, 'enregistrer'], ['nom' => 'coffre_jouets.jouets.enregistrer'] + $modifier);
        $routes->post($jouet.'/transferer', [JouetsController::class, 'transferer'], ['nom' => 'coffre_jouets.jouets.transferer'] + $transferer);
        $routes->post($jouet.'/sortir', [JouetsController::class, 'sortir'], ['nom' => 'coffre_jouets.jouets.sortir'] + $sortir);
        $routes->post($jouet.'/annuler-sortie', [JouetsController::class, 'annulerSortie'], ['nom' => 'coffre_jouets.jouets.annuler_sortie'] + $sortir);
        $routes->post($jouet.'/public', [JouetsController::class, 'proposer'], ['nom' => 'coffre_jouets.jouets.public'] + $modifier);
        $routes->post($jouet.'/corbeille', [JouetsController::class, 'corbeille'], ['nom' => 'coffre_jouets.jouets.corbeille', 'permission' => Permissions::CORBEILLE]);

        $routes->post($jouet.'/medias', [MediasController::class, 'ajouter'], ['nom' => 'coffre_jouets.medias.ajouter'] + $modifier);
        foreach (['principale', 'monter', 'descendre', 'supprimer'] as $action) {
            $routes->post($jouet.'/medias/{media:\d+}/'.$action, [MediasController::class, $action], ['nom' => 'coffre_jouets.medias.'.$action] + $modifier);
        }

        $preter = ['permission' => Permissions::PRETER];
        $routes->get('/coffre-jouets/prets', [PretsController::class, 'liste'], ['nom' => 'coffre_jouets.prets'] + $preter);
        $routes->get('/coffre-jouets/prets/nouveau', [PretsController::class, 'nouveau'], ['nom' => 'coffre_jouets.prets.nouveau'] + $preter);
        $routes->post('/coffre-jouets/prets', [PretsController::class, 'creer'], ['nom' => 'coffre_jouets.prets.creer'] + $preter);
        $routes->post('/coffre-jouets/prets/{id:\d+}/retour', [PretsController::class, 'rendre'], ['nom' => 'coffre_jouets.prets.retour'] + $preter);
        $routes->post('/coffre-jouets/prets/{id:\d+}/prolonger', [PretsController::class, 'prolonger'], ['nom' => 'coffre_jouets.prets.prolonger'] + $preter);

        // Lien court stable (QR code) et consultation publique minimale (SPECIFICATION §4.8, ADR 0020).
        $code = '{code:'.CodePublic::MOTIF.'}';
        $routes->get('/cj/j/'.$code, [PublicController::class, 'court'], ['nom' => 'coffre_jouets.court', 'public' => true]);
        $public = ['public' => true, 'middlewares' => [ConsultationPubliqueMiddleware::class]];
        $routes->get('/public/coffre-jouets', [PublicController::class, 'liste'], ['nom' => 'coffre_jouets.public'] + $public);
        $routes->get('/public/coffre-jouets/'.$code, [PublicController::class, 'fiche'], ['nom' => 'coffre_jouets.public.fiche'] + $public);
        $routes->get('/public/coffre-jouets/'.$code.'/photo', [PublicController::class, 'photo'], ['nom' => 'coffre_jouets.public.photo'] + $public);

        $routes->get('/admin/coffre-jouets', [ReglagesController::class, 'page'], ['nom' => 'coffre_jouets.reglages'] + $gerer);
        $routes->post('/admin/coffre-jouets/coffres', [ReglagesController::class, 'creerCoffre'], ['nom' => 'coffre_jouets.reglages.coffres.creer'] + $gerer);
        $routes->post('/admin/coffre-jouets/coffres/{id:\d+}', [ReglagesController::class, 'modifierCoffre'], ['nom' => 'coffre_jouets.reglages.coffres.modifier'] + $gerer);
        $routes->post('/admin/coffre-jouets/prets', [ReglagesController::class, 'reglerPrets'], ['nom' => 'coffre_jouets.reglages.prets'] + $gerer);
    }
}
