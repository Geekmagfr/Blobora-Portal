<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Modules\Maison_patrimoine\Accueil\AFaireEquipements;
use Blobora\Modules\Maison_patrimoine\Accueil\AFaireMaison;
use Blobora\Modules\Maison_patrimoine\Accueil\RechercheChantiers;
use Blobora\Modules\Maison_patrimoine\Accueil\RechercheEquipements;
use Blobora\Modules\Maison_patrimoine\Accueil\TuileMaison;
use Blobora\Modules\Maison_patrimoine\Demo\JeuDemoMaison;
use Blobora\Modules\Maison_patrimoine\Domain\CodePublic;
use Blobora\Modules\Maison_patrimoine\Http\AccueilController;
use Blobora\Modules\Maison_patrimoine\Http\CahierController;
use Blobora\Modules\Maison_patrimoine\Http\ChantiersController;
use Blobora\Modules\Maison_patrimoine\Http\ComparaisonsController;
use Blobora\Modules\Maison_patrimoine\Http\CoutsController;
use Blobora\Modules\Maison_patrimoine\Http\CreditsController;
use Blobora\Modules\Maison_patrimoine\Http\EcheancesController;
use Blobora\Modules\Maison_patrimoine\Http\EquipementsController;
use Blobora\Modules\Maison_patrimoine\Http\FraisController;
use Blobora\Modules\Maison_patrimoine\Http\InterventionsChantierController;
use Blobora\Modules\Maison_patrimoine\Http\InterventionsEquipementController;
use Blobora\Modules\Maison_patrimoine\Http\JalonsController;
use Blobora\Modules\Maison_patrimoine\Http\JournalMaisonController;
use Blobora\Modules\Maison_patrimoine\Http\PhotosController;
use Blobora\Modules\Maison_patrimoine\Http\ReglagesController;
use Blobora\Modules\Maison_patrimoine\Http\RelevesController;
use Blobora\Modules\Maison_patrimoine\Http\RubriquesController;
use Blobora\Modules\Maison_patrimoine\Http\SinistresController;
use Blobora\Modules\Maison_patrimoine\Http\TarifsController;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CibleChampsChantier;
use Blobora\Modules\Maison_patrimoine\Service\CorbeilleChantiers;
use Blobora\Modules\Maison_patrimoine\Service\CorbeilleCredits;
use Blobora\Modules\Maison_patrimoine\Service\CorbeilleEquipements;
use Blobora\Modules\Maison_patrimoine\Service\CorbeilleFrais;
use Blobora\Modules\Maison_patrimoine\Service\CorbeilleJournalMaison;
use Blobora\Modules\Maison_patrimoine\Service\CorbeilleSinistres;
use Blobora\Modules\Maison_patrimoine\Service\LiensTiersMaison;
use Blobora\Modules\Maison_patrimoine\Service\ReferencesListesMaison;

/**
 * Module Maison & Patrimoine (modules/maison_patrimoine/SPECIFICATION.md) : pièces de la
 * maison, chantiers avec jalons, coûts et photos, comparateur Avant / Après, équipements avec
 * garanties et entretien, frais fixes et tarifs de l'énergie, crédit immobilier. Aucune page publique, aucune dépendance envers un autre module.
 */
final class Module extends ModuleAbstrait
{
    public const ID = 'maison_patrimoine';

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
        return ['libelle' => 'maison_patrimoine.espace.libelle', 'libelle_court' => 'maison_patrimoine.espace.court', 'ordre' => 28, 'route' => 'maison_patrimoine.accueil'];
    }

    public function menu(): array
    {
        return [
            ['libelle' => 'maison_patrimoine.navigation.accueil', 'route' => 'maison_patrimoine.accueil', 'permission' => Permissions::CONSULTER, 'ordre' => 50],
            ['libelle' => 'maison_patrimoine.navigation.chantiers', 'route' => 'maison_patrimoine.chantiers', 'permission' => Permissions::CONSULTER, 'ordre' => 51],
            ['libelle' => 'maison_patrimoine.navigation.couts', 'route' => 'maison_patrimoine.couts', 'permission' => Permissions::FINANCES, 'ordre' => 52],
            ['libelle' => 'maison_patrimoine.navigation.equipements', 'route' => 'maison_patrimoine.equipements', 'permission' => Permissions::CONSULTER, 'ordre' => 53],
            ['libelle' => 'maison_patrimoine.navigation.frais', 'route' => 'maison_patrimoine.frais', 'permission' => Permissions::FINANCES, 'ordre' => 54],
            ['libelle' => 'maison_patrimoine.navigation.credits', 'route' => 'maison_patrimoine.credits', 'permission' => Permissions::FINANCES, 'ordre' => 55],
            ['libelle' => 'maison_patrimoine.navigation.releves', 'route' => 'maison_patrimoine.releves', 'permission' => Permissions::CONSULTER, 'ordre' => 56],
            ['libelle' => 'maison_patrimoine.navigation.sinistres', 'route' => 'maison_patrimoine.sinistres', 'permission' => Permissions::CONSULTER, 'ordre' => 57],
            ['libelle' => 'maison_patrimoine.navigation.journal', 'route' => 'maison_patrimoine.journal', 'permission' => Permissions::CONSULTER, 'ordre' => 58],
            ['libelle' => 'maison_patrimoine.navigation.reglages_espace', 'route' => 'maison_patrimoine.reglages', 'permission' => Permissions::GERER, 'ordre' => 59],
            ['libelle' => 'maison_patrimoine.navigation.reglages', 'route' => 'maison_patrimoine.reglages', 'permission' => Permissions::GERER, 'ordre' => 28,
                'section' => 'administration', 'resume' => 'maison_patrimoine.navigation.reglages_resume', 'prefixe' => '/admin/maison-patrimoine'],
        ];
    }

    public function tuiles(Container $conteneur): array
    {
        return [$conteneur->get(TuileMaison::class)];
    }

    public function aFaire(Container $conteneur): array
    {
        return [$conteneur->get(AFaireMaison::class), $conteneur->get(AFaireEquipements::class)];
    }

    public function actionsRapides(): array
    {
        return [
            ['libelle' => 'maison_patrimoine.actions_rapides.chantier', 'route' => 'maison_patrimoine.chantiers.nouveau', 'permission' => Permissions::CREER, 'ordre' => 19],
            ['libelle' => 'maison_patrimoine.actions_rapides.photos', 'route' => 'maison_patrimoine.photos.choisir', 'permission' => Permissions::MODIFIER, 'ordre' => 20],
        ];
    }

    public function recherches(Container $conteneur): array
    {
        return [$conteneur->get(RechercheChantiers::class), $conteneur->get(RechercheEquipements::class)];
    }

    public function corbeilles(Container $conteneur): array
    {
        return [$conteneur->get(CorbeilleChantiers::class), $conteneur->get(CorbeilleEquipements::class), $conteneur->get(CorbeilleFrais::class), $conteneur->get(CorbeilleCredits::class),
            $conteneur->get(CorbeilleSinistres::class), $conteneur->get(CorbeilleJournalMaison::class)];
    }

    public function jeuxDemo(Container $conteneur): array
    {
        return [$conteneur->get(JeuDemoMaison::class)];
    }

    public function liensTiers(Container $conteneur): array
    {
        return [$conteneur->get(LiensTiersMaison::class)];
    }

    public function ciblesChamps(Container $conteneur): array
    {
        return [$conteneur->get(CibleChampsChantier::class)];
    }

    public function referencesListes(Container $conteneur): array
    {
        return [new ReferencesListesMaison($conteneur->get(Connexion::class))];
    }

    public function routes(RouteCollection $routes): void
    {
        $voir = ['permission' => Permissions::CONSULTER];
        $creer = ['permission' => Permissions::CREER];
        $modifier = ['permission' => Permissions::MODIFIER];
        $finances = ['permission' => Permissions::FINANCES];
        $gerer = ['permission' => Permissions::GERER];
        $base = '/maison-patrimoine';
        $chantier = $base.'/chantiers/{code:'.CodePublic::MOTIF.'}';
        $uuid = '{uuid:[0-9a-f-]{36}}';

        $routes->get($base, [AccueilController::class, 'page'], ['nom' => 'maison_patrimoine.accueil'] + $voir);
        $routes->get($base.'/chantiers', [ChantiersController::class, 'liste'], ['nom' => 'maison_patrimoine.chantiers'] + $voir);
        $routes->get($base.'/chantiers/nouveau', [ChantiersController::class, 'nouveau'], ['nom' => 'maison_patrimoine.chantiers.nouveau'] + $creer);
        $routes->post($base.'/chantiers', [ChantiersController::class, 'creer'], ['nom' => 'maison_patrimoine.chantiers.creer'] + $creer);
        $routes->get($chantier, [ChantiersController::class, 'fiche'], ['nom' => 'maison_patrimoine.chantiers.fiche'] + $voir);
        $routes->get($chantier.'/modifier', [ChantiersController::class, 'edition'], ['nom' => 'maison_patrimoine.chantiers.edition'] + $modifier);
        $routes->post($chantier, [ChantiersController::class, 'enregistrer'], ['nom' => 'maison_patrimoine.chantiers.enregistrer'] + $modifier);
        $routes->post($chantier.'/etat', [ChantiersController::class, 'etat'], ['nom' => 'maison_patrimoine.chantiers.etat'] + $modifier);
        $routes->post($chantier.'/corbeille', [ChantiersController::class, 'corbeille'], ['nom' => 'maison_patrimoine.chantiers.corbeille', 'permission' => Permissions::CORBEILLE]);

        $routes->post($chantier.'/jalons', [JalonsController::class, 'creer'], ['nom' => 'maison_patrimoine.jalons.creer'] + $modifier);
        $routes->get($chantier.'/jalons/{id:\d+}/modifier', [JalonsController::class, 'edition'], ['nom' => 'maison_patrimoine.jalons.edition'] + $modifier);
        $routes->post($chantier.'/jalons/{id:\d+}', [JalonsController::class, 'enregistrer'], ['nom' => 'maison_patrimoine.jalons.enregistrer'] + $modifier);
        foreach (['commencer', 'terminer', 'monter', 'descendre', 'supprimer'] as $action) {
            $routes->post($chantier.'/jalons/{id:\d+}/'.$action, [JalonsController::class, $action], ['nom' => 'maison_patrimoine.jalons.'.$action] + $modifier);
        }

        $cahier = $chantier.'/cahier';
        $routes->get($cahier, [CahierController::class, 'page'], ['nom' => 'maison_patrimoine.cahier'] + $voir);
        $routes->post($cahier, [CahierController::class, 'creer'], ['nom' => 'maison_patrimoine.cahier.creer'] + $modifier);
        $routes->get($cahier.'/pdf', [CahierController::class, 'pdf'], ['nom' => 'maison_patrimoine.cahier.pdf'] + $voir);
        $routes->get($cahier.'/planches/{numero:[1-9]}', [CahierController::class, 'planche'], ['nom' => 'maison_patrimoine.cahier.planche'] + $voir);
        $routes->get($cahier.'/maquette', [CahierController::class, 'maquette'], ['nom' => 'maison_patrimoine.cahier.maquette'] + $voir);
        $routes->get($cahier.'/maquette/sketchup', [CahierController::class, 'sketchup'], ['nom' => 'maison_patrimoine.cahier.sketchup'] + $voir);
        $routes->get($cahier.'/plan', [CahierController::class, 'plan'], ['nom' => 'maison_patrimoine.cahier.plan'] + $modifier);
        $routes->post($cahier.'/plan', [CahierController::class, 'enregistrerPlan'], ['nom' => 'maison_patrimoine.cahier.plan.enregistrer'] + $modifier);
        $routes->post($cahier.'/plan/retirer', [CahierController::class, 'retirerPlan'], ['nom' => 'maison_patrimoine.cahier.plan.retirer'] + $modifier);
        $routes->get($cahier.'/rubriques/nouvelle', [RubriquesController::class, 'nouvelle'], ['nom' => 'maison_patrimoine.rubriques.nouvelle'] + $modifier);
        $routes->post($cahier.'/rubriques', [RubriquesController::class, 'creer'], ['nom' => 'maison_patrimoine.rubriques.creer'] + $modifier);
        $routes->get($cahier.'/rubriques/{id:\d+}/modifier', [RubriquesController::class, 'edition'], ['nom' => 'maison_patrimoine.rubriques.edition'] + $modifier);
        $routes->post($cahier.'/rubriques/{id:\d+}', [RubriquesController::class, 'enregistrer'], ['nom' => 'maison_patrimoine.rubriques.enregistrer'] + $modifier);
        foreach (['monter', 'descendre', 'supprimer'] as $action) {
            $routes->post($cahier.'/rubriques/{id:\d+}/'.$action, [RubriquesController::class, $action], ['nom' => 'maison_patrimoine.rubriques.'.$action] + $modifier);
        }

        $routes->get($base.'/photos/ajouter', [PhotosController::class, 'choisir'], ['nom' => 'maison_patrimoine.photos.choisir'] + $modifier);
        $routes->get($chantier.'/images/'.$uuid, [PhotosController::class, 'image'], ['nom' => 'maison_patrimoine.photos.image'] + $voir);
        $routes->get($chantier.'/images/'.$uuid.'/miniature', [PhotosController::class, 'miniature'], ['nom' => 'maison_patrimoine.photos.miniature'] + $voir);
        $routes->get($chantier.'/photos/ajouter', [PhotosController::class, 'nouvelles'], ['nom' => 'maison_patrimoine.photos.nouvelles'] + $modifier);
        $routes->post($chantier.'/photos', [PhotosController::class, 'ajouter'], ['nom' => 'maison_patrimoine.photos.ajouter'] + $modifier);
        $routes->get($chantier.'/photos/{id:\d+}/modifier', [PhotosController::class, 'edition'], ['nom' => 'maison_patrimoine.photos.edition'] + $modifier);
        $routes->post($chantier.'/photos/{id:\d+}', [PhotosController::class, 'enregistrer'], ['nom' => 'maison_patrimoine.photos.enregistrer'] + $modifier);
        foreach (['principale', 'supprimer'] as $action) {
            $routes->post($chantier.'/photos/{id:\d+}/'.$action, [PhotosController::class, $action], ['nom' => 'maison_patrimoine.photos.'.$action] + $modifier);
        }

        $routes->get($chantier.'/comparaisons/nouvelle', [ComparaisonsController::class, 'nouvelle'], ['nom' => 'maison_patrimoine.comparaisons.nouvelle'] + $modifier);
        $routes->post($chantier.'/comparaisons', [ComparaisonsController::class, 'creer'], ['nom' => 'maison_patrimoine.comparaisons.creer'] + $modifier);
        $routes->get($chantier.'/comparaisons/{id:\d+}/modifier', [ComparaisonsController::class, 'edition'], ['nom' => 'maison_patrimoine.comparaisons.edition'] + $modifier);
        $routes->post($chantier.'/comparaisons/{id:\d+}', [ComparaisonsController::class, 'enregistrer'], ['nom' => 'maison_patrimoine.comparaisons.enregistrer'] + $modifier);
        foreach (['monter', 'descendre', 'supprimer'] as $action) {
            $routes->post($chantier.'/comparaisons/{id:\d+}/'.$action, [ComparaisonsController::class, $action], ['nom' => 'maison_patrimoine.comparaisons.'.$action] + $modifier);
        }

        $routes->get($base.'/couts', [CoutsController::class, 'page'], ['nom' => 'maison_patrimoine.couts'] + $finances);
        $routes->get($base.'/couts/export', [CoutsController::class, 'export'], ['nom' => 'maison_patrimoine.couts.export'] + $finances);
        $routes->get($chantier.'/couts/nouveau', [CoutsController::class, 'nouvelle'], ['nom' => 'maison_patrimoine.couts.nouvelle'] + $finances);
        $routes->post($chantier.'/couts', [CoutsController::class, 'creer'], ['nom' => 'maison_patrimoine.couts.creer'] + $finances);
        $routes->get($chantier.'/couts/{id:\d+}/modifier', [CoutsController::class, 'edition'], ['nom' => 'maison_patrimoine.couts.edition'] + $finances);
        $routes->post($chantier.'/couts/{id:\d+}', [CoutsController::class, 'enregistrer'], ['nom' => 'maison_patrimoine.couts.enregistrer'] + $finances);
        $routes->post($chantier.'/couts/{id:\d+}/supprimer', [CoutsController::class, 'supprimer'], ['nom' => 'maison_patrimoine.couts.supprimer'] + $finances);

        $liste = $base.'/equipements';
        $equipement = $liste.'/{code:'.CodePublic::MOTIF.'}';
        $routes->get($liste, [EquipementsController::class, 'liste'], ['nom' => 'maison_patrimoine.equipements'] + $voir);
        $routes->get($liste.'/nouveau', [EquipementsController::class, 'nouveau'], ['nom' => 'maison_patrimoine.equipements.nouveau'] + $creer);
        $routes->post($liste, [EquipementsController::class, 'creer'], ['nom' => 'maison_patrimoine.equipements.creer'] + $creer);
        $routes->get($equipement, [EquipementsController::class, 'fiche'], ['nom' => 'maison_patrimoine.equipements.fiche'] + $voir);
        $routes->get($equipement.'/modifier', [EquipementsController::class, 'edition'], ['nom' => 'maison_patrimoine.equipements.edition'] + $modifier);
        $routes->post($equipement, [EquipementsController::class, 'enregistrer'], ['nom' => 'maison_patrimoine.equipements.enregistrer'] + $modifier);
        $routes->post($equipement.'/corbeille', [EquipementsController::class, 'corbeille'], ['nom' => 'maison_patrimoine.equipements.corbeille', 'permission' => Permissions::CORBEILLE]);

        $routes->get($equipement.'/garanties/nouvelle', [EcheancesController::class, 'nouvelleGarantie'], ['nom' => 'maison_patrimoine.garanties.nouvelle'] + $modifier);
        $routes->post($equipement.'/garanties', [EcheancesController::class, 'creerGarantie'], ['nom' => 'maison_patrimoine.garanties.creer'] + $modifier);
        $routes->get($equipement.'/garanties/{id:\d+}/modifier', [EcheancesController::class, 'editionGarantie'], ['nom' => 'maison_patrimoine.garanties.edition'] + $modifier);
        $routes->post($equipement.'/garanties/{id:\d+}', [EcheancesController::class, 'enregistrerGarantie'], ['nom' => 'maison_patrimoine.garanties.enregistrer'] + $modifier);
        $routes->post($equipement.'/garanties/{id:\d+}/supprimer', [EcheancesController::class, 'supprimerGarantie'], ['nom' => 'maison_patrimoine.garanties.supprimer'] + $modifier);
        $routes->get($equipement.'/entretiens/nouveau', [EcheancesController::class, 'nouvelEntretien'], ['nom' => 'maison_patrimoine.entretiens.nouveau'] + $modifier);
        $routes->post($equipement.'/entretiens', [EcheancesController::class, 'creerEntretien'], ['nom' => 'maison_patrimoine.entretiens.creer'] + $modifier);
        $routes->get($equipement.'/entretiens/{id:\d+}/modifier', [EcheancesController::class, 'editionEntretien'], ['nom' => 'maison_patrimoine.entretiens.edition'] + $modifier);
        $routes->post($equipement.'/entretiens/{id:\d+}', [EcheancesController::class, 'enregistrerEntretien'], ['nom' => 'maison_patrimoine.entretiens.enregistrer'] + $modifier);
        $routes->post($equipement.'/entretiens/{id:\d+}/fait', [EcheancesController::class, 'fait'], ['nom' => 'maison_patrimoine.entretiens.fait'] + $modifier);
        $routes->post($equipement.'/entretiens/{id:\d+}/supprimer', [EcheancesController::class, 'supprimerEntretien'], ['nom' => 'maison_patrimoine.entretiens.supprimer'] + $modifier);

        // Mêmes écrans pour les interventions d'un équipement et d'un chantier.
        foreach (['interventions' => [$equipement, InterventionsEquipementController::class], 'interventions_chantier' => [$chantier, InterventionsChantierController::class]] as $nom => [$fiche, $classe]) {
            $nom = 'maison_patrimoine.'.$nom;
            $intervention = $fiche.'/interventions/{id:\d+}';
            $routes->get($fiche.'/interventions/nouvelle', [$classe, 'nouvelle'], ['nom' => $nom.'.nouvelle'] + $modifier);
            $routes->post($fiche.'/interventions', [$classe, 'creer'], ['nom' => $nom.'.creer'] + $modifier);
            $routes->get($intervention.'/modifier', [$classe, 'edition'], ['nom' => $nom.'.edition'] + $modifier);
            $routes->post($intervention, [$classe, 'enregistrer'], ['nom' => $nom.'.enregistrer'] + $modifier);
            $routes->post($intervention.'/supprimer', [$classe, 'supprimer'], ['nom' => $nom.'.supprimer'] + $modifier);
            $routes->post($intervention.'/photos', [$classe, 'ajouterPhotos'], ['nom' => $nom.'.photos.ajouter'] + $modifier);
            $routes->post($intervention.'/photos/{photo:\d+}/supprimer', [$classe, 'supprimerPhoto'], ['nom' => $nom.'.photos.supprimer'] + $modifier);
            $routes->get($intervention.'/images/'.$uuid, [$classe, 'image'], ['nom' => $nom.'.image'] + $voir);
            $routes->get($intervention.'/images/'.$uuid.'/miniature', [$classe, 'miniature'], ['nom' => $nom.'.miniature'] + $voir);
        }

        // Frais fixes et tarifs : tout est réservé à `finances` (SPECIFICATION §8).
        $frais = $base.'/frais/{code:'.CodePublic::MOTIF.'}';
        $routes->get($base.'/frais', [FraisController::class, 'liste'], ['nom' => 'maison_patrimoine.frais'] + $finances);
        $routes->get($base.'/frais/nouveau', [FraisController::class, 'nouveau'], ['nom' => 'maison_patrimoine.frais.nouveau'] + $finances);
        $routes->post($base.'/frais', [FraisController::class, 'creer'], ['nom' => 'maison_patrimoine.frais.creer'] + $finances);
        $routes->get($frais, [FraisController::class, 'fiche'], ['nom' => 'maison_patrimoine.frais.fiche'] + $finances);
        $routes->get($frais.'/modifier', [FraisController::class, 'edition'], ['nom' => 'maison_patrimoine.frais.edition'] + $finances);
        $routes->post($frais, [FraisController::class, 'enregistrer'], ['nom' => 'maison_patrimoine.frais.enregistrer'] + $finances);
        $routes->post($frais.'/montants', [FraisController::class, 'ajouterMontant'], ['nom' => 'maison_patrimoine.frais.montants.ajouter'] + $finances);
        $routes->post($frais.'/montants/{id:\d+}/supprimer', [FraisController::class, 'supprimerMontant'], ['nom' => 'maison_patrimoine.frais.montants.supprimer'] + $finances);
        $routes->post($frais.'/corbeille', [FraisController::class, 'corbeille'], ['nom' => 'maison_patrimoine.frais.corbeille'] + $finances);

        $routes->get($base.'/tarifs', [TarifsController::class, 'liste'], ['nom' => 'maison_patrimoine.tarifs'] + $finances);
        $routes->get($base.'/tarifs/nouveau', [TarifsController::class, 'nouveau'], ['nom' => 'maison_patrimoine.tarifs.nouveau'] + $finances);
        $routes->post($base.'/tarifs', [TarifsController::class, 'creer'], ['nom' => 'maison_patrimoine.tarifs.creer'] + $finances);
        $routes->get($base.'/tarifs/{id:\d+}/modifier', [TarifsController::class, 'edition'], ['nom' => 'maison_patrimoine.tarifs.edition'] + $finances);
        $routes->post($base.'/tarifs/{id:\d+}', [TarifsController::class, 'enregistrer'], ['nom' => 'maison_patrimoine.tarifs.enregistrer'] + $finances);
        $routes->post($base.'/tarifs/{id:\d+}/supprimer', [TarifsController::class, 'supprimer'], ['nom' => 'maison_patrimoine.tarifs.supprimer'] + $finances);

        // Crédit immobilier : tout est réservé à `finances` (SPECIFICATION §9).
        $credit = $base.'/credits/{code:'.CodePublic::MOTIF.'}';
        $routes->get($base.'/credits', [CreditsController::class, 'liste'], ['nom' => 'maison_patrimoine.credits'] + $finances);
        $routes->get($base.'/credits/nouveau', [CreditsController::class, 'nouveau'], ['nom' => 'maison_patrimoine.credits.nouveau'] + $finances);
        $routes->post($base.'/credits', [CreditsController::class, 'creer'], ['nom' => 'maison_patrimoine.credits.creer'] + $finances);
        $routes->get($credit, [CreditsController::class, 'fiche'], ['nom' => 'maison_patrimoine.credits.fiche'] + $finances);
        $routes->get($credit.'/modifier', [CreditsController::class, 'edition'], ['nom' => 'maison_patrimoine.credits.edition'] + $finances);
        $routes->post($credit, [CreditsController::class, 'enregistrer'], ['nom' => 'maison_patrimoine.credits.enregistrer'] + $finances);
        $routes->get($credit.'/import', [CreditsController::class, 'importer'], ['nom' => 'maison_patrimoine.credits.import'] + $finances);
        $routes->post($credit.'/import/apercu', [CreditsController::class, 'apercu'], ['nom' => 'maison_patrimoine.credits.import.apercu'] + $finances);
        $routes->post($credit.'/import', [CreditsController::class, 'enregistrerImport'], ['nom' => 'maison_patrimoine.credits.import.enregistrer'] + $finances);
        $routes->post($credit.'/echeanciers/{id:\d+}/supprimer', [CreditsController::class, 'supprimerEcheancier'], ['nom' => 'maison_patrimoine.credits.echeanciers.supprimer'] + $finances);
        $routes->post($credit.'/corbeille', [CreditsController::class, 'corbeille'], ['nom' => 'maison_patrimoine.credits.corbeille'] + $finances);

        $compteur = $base.'/releves/compteurs/{code:'.CodePublic::MOTIF.'}';
        $routes->get($base.'/releves', [RelevesController::class, 'tableau'], ['nom' => 'maison_patrimoine.releves'] + $voir);
        $routes->post($base.'/releves', [RelevesController::class, 'saisir'], ['nom' => 'maison_patrimoine.releves.saisir'] + $creer);
        $routes->get($base.'/releves/compteurs/nouveau', [RelevesController::class, 'nouveauCompteur'], ['nom' => 'maison_patrimoine.releves.compteurs.nouveau'] + $gerer);
        $routes->post($base.'/releves/compteurs', [RelevesController::class, 'creerCompteur'], ['nom' => 'maison_patrimoine.releves.compteurs.creer'] + $gerer);
        $routes->get($compteur, [RelevesController::class, 'compteur'], ['nom' => 'maison_patrimoine.releves.compteurs.fiche'] + $voir);
        $routes->get($compteur.'/modifier', [RelevesController::class, 'editionCompteur'], ['nom' => 'maison_patrimoine.releves.compteurs.edition'] + $gerer);
        $routes->post($compteur, [RelevesController::class, 'enregistrerCompteur'], ['nom' => 'maison_patrimoine.releves.compteurs.enregistrer'] + $gerer);
        $routes->post($compteur.'/supprimer', [RelevesController::class, 'supprimerCompteur'], ['nom' => 'maison_patrimoine.releves.compteurs.supprimer'] + $gerer);
        $routes->get($compteur.'/import', [RelevesController::class, 'importer'], ['nom' => 'maison_patrimoine.releves.import'] + $creer);
        $routes->post($compteur.'/import/apercu', [RelevesController::class, 'apercu'], ['nom' => 'maison_patrimoine.releves.import.apercu'] + $creer);
        $routes->post($compteur.'/import', [RelevesController::class, 'enregistrerImport'], ['nom' => 'maison_patrimoine.releves.import.enregistrer'] + $creer);
        $routes->post($compteur.'/releves/{id:\d+}/supprimer', [RelevesController::class, 'supprimerReleve'], ['nom' => 'maison_patrimoine.releves.supprimer'] + $modifier);

        $sinistre = $base.'/sinistres/{code:'.CodePublic::MOTIF.'}';
        $routes->get($base.'/sinistres', [SinistresController::class, 'liste'], ['nom' => 'maison_patrimoine.sinistres'] + $voir);
        $routes->get($base.'/sinistres/nouveau', [SinistresController::class, 'nouveau'], ['nom' => 'maison_patrimoine.sinistres.nouveau'] + $creer);
        $routes->post($base.'/sinistres', [SinistresController::class, 'creer'], ['nom' => 'maison_patrimoine.sinistres.creer'] + $creer);
        $routes->get($sinistre, [SinistresController::class, 'fiche'], ['nom' => 'maison_patrimoine.sinistres.fiche'] + $voir);
        $routes->get($sinistre.'/modifier', [SinistresController::class, 'edition'], ['nom' => 'maison_patrimoine.sinistres.edition'] + $modifier);
        $routes->post($sinistre, [SinistresController::class, 'enregistrer'], ['nom' => 'maison_patrimoine.sinistres.enregistrer'] + $modifier);
        $routes->post($sinistre.'/corbeille', [SinistresController::class, 'corbeille'], ['nom' => 'maison_patrimoine.sinistres.corbeille'] + ['permission' => Permissions::CORBEILLE]);
        $routes->post($sinistre.'/photos', [SinistresController::class, 'ajouterPhotos'], ['nom' => 'maison_patrimoine.sinistres.photos.ajouter'] + $modifier);
        $routes->post($sinistre.'/photos/{photo:\d+}/supprimer', [SinistresController::class, 'supprimerPhoto'], ['nom' => 'maison_patrimoine.sinistres.photos.supprimer'] + $modifier);
        $routes->get($sinistre.'/images/'.$uuid, [SinistresController::class, 'image'], ['nom' => 'maison_patrimoine.sinistres.image'] + $voir);
        $routes->get($sinistre.'/images/'.$uuid.'/miniature', [SinistresController::class, 'miniature'], ['nom' => 'maison_patrimoine.sinistres.miniature'] + $voir);
        $routes->post($sinistre.'/assurance', [SinistresController::class, 'assurance'], ['nom' => 'maison_patrimoine.sinistres.assurance'] + $finances);
        $routes->post($sinistre.'/montants', [SinistresController::class, 'ajouterMontant'], ['nom' => 'maison_patrimoine.sinistres.montants.ajouter'] + $finances);
        $routes->post($sinistre.'/montants/{id:\d+}/supprimer', [SinistresController::class, 'supprimerMontant'], ['nom' => 'maison_patrimoine.sinistres.montants.supprimer'] + $finances);

        $entree = $base.'/journal/{code:'.CodePublic::MOTIF.'}';
        $routes->get($base.'/journal', [JournalMaisonController::class, 'liste'], ['nom' => 'maison_patrimoine.journal'] + $voir);
        $routes->post($base.'/journal', [JournalMaisonController::class, 'creer'], ['nom' => 'maison_patrimoine.journal.creer'] + $creer);
        $routes->get($entree.'/modifier', [JournalMaisonController::class, 'edition'], ['nom' => 'maison_patrimoine.journal.edition'] + $creer);
        $routes->post($entree, [JournalMaisonController::class, 'enregistrer'], ['nom' => 'maison_patrimoine.journal.enregistrer'] + $creer);
        $routes->post($entree.'/corbeille', [JournalMaisonController::class, 'corbeille'], ['nom' => 'maison_patrimoine.journal.corbeille'] + $creer);
        $routes->post($entree.'/photos', [JournalMaisonController::class, 'ajouterPhotos'], ['nom' => 'maison_patrimoine.journal.photos.ajouter'] + $creer);
        $routes->post($entree.'/photos/{photo:\d+}/supprimer', [JournalMaisonController::class, 'supprimerPhoto'], ['nom' => 'maison_patrimoine.journal.photos.supprimer'] + $creer);
        $routes->get($entree.'/images/'.$uuid, [JournalMaisonController::class, 'image'], ['nom' => 'maison_patrimoine.journal.image'] + $voir);
        $routes->get($entree.'/images/'.$uuid.'/miniature', [JournalMaisonController::class, 'miniature'], ['nom' => 'maison_patrimoine.journal.miniature'] + $voir);

        $routes->get('/admin/maison-patrimoine', [ReglagesController::class, 'page'], ['nom' => 'maison_patrimoine.reglages'] + $gerer);
        $routes->post('/admin/maison-patrimoine/pieces', [ReglagesController::class, 'creer'], ['nom' => 'maison_patrimoine.pieces.creer'] + $gerer);
        $routes->post('/admin/maison-patrimoine/pieces/courantes', [ReglagesController::class, 'courantes'], ['nom' => 'maison_patrimoine.pieces.courantes'] + $gerer);
        $routes->post('/admin/maison-patrimoine/pieces/{id:\d+}', [ReglagesController::class, 'modifier'], ['nom' => 'maison_patrimoine.pieces.modifier'] + $gerer);
        $routes->post('/admin/maison-patrimoine/pieces/{id:\d+}/supprimer', [ReglagesController::class, 'supprimer'], ['nom' => 'maison_patrimoine.pieces.supprimer'] + $gerer);
    }
}
