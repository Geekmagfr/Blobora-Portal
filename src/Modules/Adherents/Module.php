<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents;

use PortailAsso\Core\Domain\Adhesion\AdhesionsInterface;
use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Module\ModuleAbstrait;
use PortailAsso\Modules\Adherents\Accueil\AFaireAdherents;
use PortailAsso\Modules\Adherents\Accueil\TuileAdherents;
use PortailAsso\Modules\Adherents\Http\AdherentsController;
use PortailAsso\Modules\Adherents\Http\AnnuaireController;
use PortailAsso\Modules\Adherents\Http\ReglagesAdherentsController;
use PortailAsso\Modules\Adherents\Infrastructure\LiensTiersAdherents;
use PortailAsso\Modules\Adherents\Service\LiaisonAdhesion;
use PortailAsso\Modules\Adherents\Service\StatutsAdhesion;
use PortailAsso\Modules\Adherents\Taches\NettoyageAnnuaire;
use PortailAsso\Modules\Caisse\ContributeurCaisseInterface;

/**
 * Module Adhérents (modules/adherents/SPECIFICATION.md §4) : adhésions de 12 mois
 * glissants payées par la Caisse, statut « à jour », listes, alerte dans le prêt.
 * Annuaire des membres consenti (phase 34, §5).
 */
final class Module extends ModuleAbstrait implements ContributeurCaisseInterface
{
    public const ID = 'adherents';

    public function id(): string
    {
        return self::ID;
    }

    public function libelle(): string
    {
        return 'adherents.module.nom';
    }

    public function version(): string
    {
        return '1.1.1';
    }

    public function dependances(): array
    {
        return ['core' => '>=1.10', 'caisse' => '>=1.2.1'];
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
        $conteneur->definir(AdhesionsInterface::class, static fn (Container $c): AdhesionsInterface => $c->get(StatutsAdhesion::class));
    }

    public function liaisonsCaisse(Container $conteneur): array
    {
        return [$conteneur->get(LiaisonAdhesion::class)];
    }

    public function espace(): array
    {
        return ['libelle' => 'adherents.espace.libelle', 'libelle_court' => 'adherents.espace.court', 'icone' => '🪪', 'ordre' => 30, 'barre' => 90, 'route' => 'adherents.liste'];
    }

    public function menu(): array
    {
        return [
            ['libelle' => 'adherents.navigation.liste', 'route' => 'adherents.liste', 'permission' => Permissions::VOIR, 'ordre' => 30],
            ['libelle' => 'adherents.navigation.adherer', 'route' => 'adherents.adherer', 'permission' => Permissions::ADHERER, 'ordre' => 31],
            ['libelle' => 'adherents.navigation.annuaire', 'route' => 'adherents.annuaire', 'permission' => Permissions::ANNUAIRE_VOIR, 'ordre' => 32],
            ['libelle' => 'adherents.navigation.reglages', 'route' => 'adherents.reglages', 'permission' => Permissions::CONFIGURER, 'ordre' => 30,
                'section' => 'administration', 'icone' => '🪪', 'resume' => 'adherents.navigation.reglages_resume', 'prefixe' => '/admin/adherents'],
        ];
    }

    public function tuiles(Container $conteneur): array
    {
        return [$conteneur->get(TuileAdherents::class)];
    }

    public function aFaire(Container $conteneur): array
    {
        return [$conteneur->get(AFaireAdherents::class)];
    }

    public function actionsRapides(): array
    {
        return [['libelle' => 'adherents.actions_rapides.adherer', 'route' => 'adherents.adherer', 'icone' => '🪪', 'permission' => Permissions::ADHERER, 'ordre' => 30]];
    }

    public function taches(Container $conteneur): array
    {
        return [$conteneur->get(NettoyageAnnuaire::class)];
    }

    public function liensTiers(Container $conteneur): array
    {
        return [$conteneur->get(LiensTiersAdherents::class)];
    }

    public function routes(RouteCollection $routes): void
    {
        $voir = ['permission' => Permissions::VOIR];
        $adherer = ['permission' => Permissions::ADHERER];
        $configurer = ['permission' => Permissions::CONFIGURER];
        $routes->get('/adherents', [AdherentsController::class, 'liste'], ['nom' => 'adherents.liste'] + $voir);
        $routes->get('/adherents/adherer', [AdherentsController::class, 'formulaire'], ['nom' => 'adherents.adherer'] + $adherer);
        $routes->post('/adherents/adhesions', [AdherentsController::class, 'adherer'], ['nom' => 'adherents.adhesions.creer'] + $adherer);
        $routes->get('/adherents/export', [AdherentsController::class, 'export'], ['nom' => 'adherents.export', 'permission' => Permissions::EXPORTER]);
        $routes->get('/adherents/{id:\d+}', [AdherentsController::class, 'fiche'], ['nom' => 'adherents.fiche'] + $voir);
        $annuaire = ['permission' => Permissions::ANNUAIRE_VOIR];
        $gerer = ['permission' => Permissions::ANNUAIRE_GERER];
        $routes->get('/annuaire', [AnnuaireController::class, 'grille'], ['nom' => 'adherents.annuaire'] + $annuaire);
        $routes->get('/annuaire/ma-fiche', [AnnuaireController::class, 'maFiche'], ['nom' => 'adherents.annuaire.ma_fiche'] + $annuaire);
        $routes->post('/annuaire/ma-fiche', [AnnuaireController::class, 'enregistrerMaFiche'], ['nom' => 'adherents.annuaire.ma_fiche.enregistrer'] + $annuaire);
        $routes->post('/annuaire/ma-fiche/retirer', [AnnuaireController::class, 'retirerMaFiche'], ['nom' => 'adherents.annuaire.ma_fiche.retirer'] + $annuaire);
        $routes->get('/annuaire/personnes/{id:\d+}', [AnnuaireController::class, 'ficheGeree'], ['nom' => 'adherents.annuaire.personne'] + $gerer);
        $routes->post('/annuaire/personnes/{id:\d+}', [AnnuaireController::class, 'enregistrerFicheGeree'], ['nom' => 'adherents.annuaire.personne.enregistrer'] + $gerer);
        $routes->post('/annuaire/personnes/{id:\d+}/retirer', [AnnuaireController::class, 'retirerFicheGeree'], ['nom' => 'adherents.annuaire.personne.retirer'] + $gerer);
        $routes->get('/annuaire/{id:\d+}', [AnnuaireController::class, 'fiche'], ['nom' => 'adherents.annuaire.fiche'] + $annuaire);
        $routes->get('/annuaire/{id:\d+}/photo', [AnnuaireController::class, 'photoGrande'], ['nom' => 'adherents.annuaire.photo'] + $annuaire);
        $routes->get('/annuaire/{id:\d+}/miniature', [AnnuaireController::class, 'photo'], ['nom' => 'adherents.annuaire.miniature'] + $annuaire);
        $routes->get('/admin/adherents', [ReglagesAdherentsController::class, 'page'], ['nom' => 'adherents.reglages'] + $configurer);
        $routes->post('/admin/adherents/seuil', [ReglagesAdherentsController::class, 'seuil'], ['nom' => 'adherents.reglages.seuil'] + $configurer);
        $routes->post('/admin/adherents/tarifs', [ReglagesAdherentsController::class, 'ajouter'], ['nom' => 'adherents.reglages.tarifs.ajouter'] + $configurer);
        $routes->post('/admin/adherents/tarifs/{id:\d+}', [ReglagesAdherentsController::class, 'modifier'], ['nom' => 'adherents.reglages.tarifs.modifier'] + $configurer);
    }
}
