<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille;

use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Enfant\ImportEnfantsInterface;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Modules\Famille\Accueil\RechercheFamille;
use Blobora\Modules\Famille\Accueil\TuileFamille;
use Blobora\Modules\Famille\Demo\JeuDemoFamille;
use Blobora\Modules\Famille\Http\AdminController;
use Blobora\Modules\Famille\Http\EnfantsController;
use Blobora\Modules\Famille\Service\AnonymisationFamille;
use Blobora\Modules\Famille\Service\CorbeilleEnfants;
use Blobora\Modules\Famille\Service\ImportEnfantsFamille;
use Blobora\Modules\Famille\Service\LiensEnfants;
use Blobora\Modules\Famille\Service\ReferentielFamille;
use Blobora\Modules\Famille\Taches\RattrapageAnonymisations;

/**
 * Module Famille — « Blobora: Famille » (modules/famille/SPECIFICATION.md) : la liste
 * commune des enfants du portail, fournie aux autres modules par le contrat du
 * noyau EnfantsInterface (ADR 0056).
 */
final class Module extends ModuleAbstrait
{
    public const ID = 'famille';

    public const EVENEMENT_ARCHIVE = 'famille.enfant.archive';

    public const EVENEMENT_REACTIVE = 'famille.enfant.reactive';

    public const EVENEMENT_SUPPRIME = 'famille.enfant.supprime';

    public function services(Container $conteneur): void
    {
        // Le référentiel du module remplace l'implémentation neutre du noyau.
        $conteneur->definir(EnfantsInterface::class, static fn (Container $c): EnfantsInterface => $c->get(ReferentielFamille::class));
        // Reprise des enfants tenus par un autre module (ADR 0057).
        $conteneur->definir(ImportEnfantsInterface::class, static fn (Container $c): ImportEnfantsInterface => $c->get(ImportEnfantsFamille::class));
        $conteneur->definir(LiensEnfants::class, static fn (Container $c): LiensEnfants => new LiensEnfants($c->get(ModuleRegistry::class)->liensEnfants($c)));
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
        return ['libelle' => 'famille.espace.libelle', 'libelle_court' => 'famille.espace.court', 'ordre' => 20, 'route' => 'famille.accueil'];
    }

    public function menu(): array
    {
        return [
            ['libelle' => 'famille.navigation.enfants', 'route' => 'famille.accueil', 'permission' => Permissions::CONSULTER, 'ordre' => 20],
            ['libelle' => 'famille.navigation.reglages_espace', 'route' => 'famille.admin', 'permission' => Permissions::GERER, 'ordre' => 21],
            ['libelle' => 'famille.navigation.reglages', 'route' => 'famille.admin', 'permission' => Permissions::GERER, 'ordre' => 20,
                'section' => 'administration', 'resume' => 'famille.navigation.reglages_resume', 'prefixe' => '/admin/famille'],
        ];
    }

    public function tuiles(Container $conteneur): array
    {
        return [$conteneur->get(TuileFamille::class)];
    }

    public function actionsRapides(): array
    {
        return [
            ['libelle' => 'famille.actions_rapides.enfant', 'route' => 'famille.enfants.nouveau', 'permission' => Permissions::ENFANTS, 'ordre' => 12],
        ];
    }

    public function recherches(Container $conteneur): array
    {
        return [$conteneur->get(RechercheFamille::class)];
    }

    public function corbeilles(Container $conteneur): array
    {
        return [$conteneur->get(CorbeilleEnfants::class)];
    }

    public function jeuxDemo(Container $conteneur): array
    {
        return [$conteneur->get(JeuDemoFamille::class)];
    }

    public function anonymisationComptes(Container $conteneur): array
    {
        return [$conteneur->get(AnonymisationFamille::class)];
    }

    public function taches(Container $conteneur): array
    {
        return [$conteneur->get(RattrapageAnonymisations::class)];
    }

    public function evenements(): array
    {
        $evenements = [];
        foreach (['archive' => self::EVENEMENT_ARCHIVE, 'reactive' => self::EVENEMENT_REACTIVE, 'supprime' => self::EVENEMENT_SUPPRIME] as $cle => $code) {
            $evenements[$code] = ['libelle' => 'famille.evenements.'.$cle.'.libelle', 'message' => 'famille.evenements.'.$cle.'.message'];
        }

        return $evenements;
    }

    public function routes(RouteCollection $routes): void
    {
        $voir = ['permission' => Permissions::CONSULTER];
        $enfants = ['permission' => Permissions::ENFANTS];
        $gerer = ['permission' => Permissions::GERER];
        $fiche = '/famille/enfants/{id:\d+}';

        $routes->get('/famille', [EnfantsController::class, 'liste'], ['nom' => 'famille.accueil'] + $voir);
        $routes->get('/famille/enfants/nouveau', [EnfantsController::class, 'nouveau'], ['nom' => 'famille.enfants.nouveau'] + $enfants);
        $routes->post('/famille/enfants', [EnfantsController::class, 'creer'], ['nom' => 'famille.enfants.creer'] + $enfants);
        $routes->get($fiche, [EnfantsController::class, 'fiche'], ['nom' => 'famille.enfants.fiche'] + $voir);
        $routes->get($fiche.'/modifier', [EnfantsController::class, 'edition'], ['nom' => 'famille.enfants.edition'] + $enfants);
        $routes->post($fiche, [EnfantsController::class, 'enregistrer'], ['nom' => 'famille.enfants.enregistrer'] + $enfants);
        $routes->post($fiche.'/photo/retirer', [EnfantsController::class, 'retirerPhoto'], ['nom' => 'famille.enfants.photo_retirer'] + $enfants);
        $routes->post($fiche.'/corbeille', [EnfantsController::class, 'corbeille'], ['nom' => 'famille.enfants.corbeille'] + $enfants);
        // Photo : servie seulement aux comptes qui voient l'enfant (jamais publique).
        $routes->get($fiche.'/photo', [EnfantsController::class, 'photo'], ['nom' => 'famille.enfants.photo'] + $voir);
        $routes->get($fiche.'/miniature', [EnfantsController::class, 'miniature'], ['nom' => 'famille.enfants.miniature'] + $voir);

        $routes->get('/admin/famille', [AdminController::class, 'page'], ['nom' => 'famille.admin'] + $gerer);
        $routes->post('/admin/famille/enfants/{id:\d+}/compte', [AdminController::class, 'compte'], ['nom' => 'famille.admin.compte'] + $gerer);
    }
}
