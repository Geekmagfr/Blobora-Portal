<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Modules\Sco\Accueil\AFaireSco;
use Blobora\Modules\Sco\Accueil\RechercheSco;
use Blobora\Modules\Sco\Accueil\TuileSco;
use Blobora\Modules\Sco\Demo\JeuDemoSco;
use Blobora\Modules\Sco\Domain\CodePublic;
use Blobora\Modules\Sco\Http\AccesController;
use Blobora\Modules\Sco\Http\DevoirsController;
use Blobora\Modules\Sco\Http\ExercicesController;
use Blobora\Modules\Sco\Http\InscriptionsController;
use Blobora\Modules\Sco\Http\JourneeController;
use Blobora\Modules\Sco\Http\LiensController;
use Blobora\Modules\Sco\Http\PhotosClasseController;
use Blobora\Modules\Sco\Http\PlanningController;
use Blobora\Modules\Sco\Http\ReglagesController;
use Blobora\Modules\Sco\Http\SortiesController;
use Blobora\Modules\Sco\Http\SouvenirsController;
use Blobora\Modules\Sco\Service\CorbeilleInscriptions;
use Blobora\Modules\Sco\Service\CorbeilleLiens;
use Blobora\Modules\Sco\Service\CorbeillePhotosClasse;
use Blobora\Modules\Sco\Service\CorbeilleSorties;
use Blobora\Modules\Sco\Service\GestionPhotosClasse;
use Blobora\Modules\Sco\Service\GestionSorties;
use Blobora\Modules\Sco\Service\LiensEnfantsSco;
use Blobora\Modules\Sco\Service\LiensTiersSco;
use Blobora\Modules\Sco\Service\ReferencesListesSco;
use Blobora\Modules\Sco\Taches\RappelsVeille;

/**
 * Module Vie scolaire (modules/sco/SPECIFICATION.md) : années et inscriptions des enfants du
 * référentiel commun (contrat EnfantsInterface, ADR 0056), emploi du temps avec semaines A/B,
 * devoirs, fournitures, signalements, vues du jour et rappel de la veille.
 */
final class Module extends ModuleAbstrait
{
    public const ID = 'sco';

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
        return ['libelle' => 'sco.espace.libelle', 'libelle_court' => 'sco.espace.court', 'ordre' => 28, 'route' => 'sco.accueil'];
    }

    public function menu(): array
    {
        $voir = Permissions::CONSULTER;

        return [
            ['libelle' => 'sco.navigation.aujourdhui', 'route' => 'sco.aujourdhui', 'permission' => $voir, 'ordre' => 40],
            ['libelle' => 'sco.navigation.demain', 'route' => 'sco.demain', 'permission' => $voir, 'ordre' => 41],
            ['libelle' => 'sco.navigation.semaine', 'route' => 'sco.semaine', 'permission' => $voir, 'ordre' => 42],
            ['libelle' => 'sco.navigation.devoirs', 'route' => 'sco.devoirs', 'permission' => $voir, 'ordre' => 43],
            ['libelle' => 'sco.navigation.exercices', 'route' => 'sco.exercices', 'permission' => $voir, 'ordre' => 43],
            ['libelle' => 'sco.navigation.inscriptions', 'route' => 'sco.inscriptions', 'permission' => $voir, 'ordre' => 44],
            ['libelle' => 'sco.navigation.sorties', 'route' => 'sco.sorties', 'permission' => $voir, 'ordre' => 44],
            ['libelle' => 'sco.navigation.photos', 'route' => 'sco.photos_classe', 'permission' => $voir, 'ordre' => 44],
            ['libelle' => 'sco.navigation.liens', 'route' => 'sco.liens', 'permission' => $voir, 'ordre' => 45],
            ['libelle' => 'sco.navigation.reglages_espace', 'route' => 'sco.reglages', 'permission' => Permissions::GERER, 'ordre' => 46],
            ['libelle' => 'sco.navigation.reglages', 'route' => 'sco.reglages', 'permission' => Permissions::GERER, 'ordre' => 28,
                'section' => 'administration', 'resume' => 'sco.navigation.reglages_resume', 'prefixe' => '/admin/vie-scolaire'],
        ];
    }

    public function tuiles(Container $conteneur): array
    {
        return [$conteneur->get(TuileSco::class)];
    }

    public function aFaire(Container $conteneur): array
    {
        return [$conteneur->get(AFaireSco::class)];
    }

    public function actionsRapides(): array
    {
        return [
            ['libelle' => 'sco.actions_rapides.devoir', 'route' => 'sco.devoirs.nouveau', 'permission' => Permissions::CREER, 'ordre' => 19],
            ['libelle' => 'sco.actions_rapides.fourniture', 'route' => 'sco.fournitures.nouvelle', 'permission' => Permissions::CREER, 'ordre' => 20],
            ['libelle' => 'sco.actions_rapides.absent', 'route' => 'sco.signalements.nouveau', 'permission' => Permissions::CREER, 'ordre' => 21],
            ['libelle' => 'sco.actions_rapides.photo_classe', 'route' => 'sco.photos_classe.nouvelle', 'permission' => Permissions::CREER, 'ordre' => 22],
        ];
    }

    public function recherches(Container $conteneur): array
    {
        return [$conteneur->get(RechercheSco::class)];
    }

    public function taches(Container $conteneur): array
    {
        return [$conteneur->get(RappelsVeille::class)];
    }

    public function corbeilles(Container $conteneur): array
    {
        return [$conteneur->get(CorbeilleInscriptions::class), $conteneur->get(CorbeilleLiens::class), $conteneur->get(CorbeilleSorties::class), $conteneur->get(CorbeillePhotosClasse::class)];
    }

    /** Photos de souvenirs et de classe : servies par le module, selon la visibilité des enfants. */
    public function photosRestreintes(): array
    {
        return [GestionSorties::TYPE, GestionPhotosClasse::TYPE];
    }

    public function jeuxDemo(Container $conteneur): array
    {
        return [$conteneur->get(JeuDemoSco::class)];
    }

    public function liensTiers(Container $conteneur): array
    {
        return [$conteneur->get(LiensTiersSco::class)];
    }

    public function liensEnfants(Container $conteneur): array
    {
        return [$conteneur->get(LiensEnfantsSco::class)];
    }

    public function referencesListes(Container $conteneur): array
    {
        return [new ReferencesListesSco($conteneur->get(Connexion::class))];
    }

    public function routes(RouteCollection $routes): void
    {
        $voir = ['permission' => Permissions::CONSULTER];
        $creer = ['permission' => Permissions::CREER];
        $modifier = ['permission' => Permissions::MODIFIER];
        $gerer = ['permission' => Permissions::GERER];
        $inscription = '/vie-scolaire/inscriptions/{code:'.CodePublic::MOTIF.'}';

        $routes->get('/vie-scolaire', [PlanningController::class, 'accueil'], ['nom' => 'sco.accueil'] + $voir);
        $routes->get('/vie-scolaire/aujourdhui', [PlanningController::class, 'aujourdhui'], ['nom' => 'sco.aujourdhui'] + $voir);
        $routes->get('/vie-scolaire/demain', [PlanningController::class, 'demain'], ['nom' => 'sco.demain'] + $voir);
        $routes->get('/vie-scolaire/semaine', [PlanningController::class, 'semaine'], ['nom' => 'sco.semaine'] + $voir);
        $routes->post('/vie-scolaire/rappel', [PlanningController::class, 'rappel'], ['nom' => 'sco.rappel'] + $voir);

        $routes->get('/vie-scolaire/inscriptions', [InscriptionsController::class, 'liste'], ['nom' => 'sco.inscriptions'] + $voir);
        $routes->get('/vie-scolaire/inscriptions/nouvelle', [InscriptionsController::class, 'nouvelle'], ['nom' => 'sco.inscriptions.nouvelle'] + $creer);
        $routes->post('/vie-scolaire/inscriptions', [InscriptionsController::class, 'creer'], ['nom' => 'sco.inscriptions.creer'] + $creer);
        $routes->get($inscription, [InscriptionsController::class, 'fiche'], ['nom' => 'sco.inscriptions.fiche'] + $voir);
        $routes->get($inscription.'/modifier', [InscriptionsController::class, 'edition'], ['nom' => 'sco.inscriptions.edition'] + $modifier);
        $routes->post($inscription, [InscriptionsController::class, 'enregistrer'], ['nom' => 'sco.inscriptions.enregistrer'] + $modifier);
        $routes->post($inscription.'/corbeille', [InscriptionsController::class, 'corbeille'], ['nom' => 'sco.inscriptions.corbeille', 'permission' => Permissions::CORBEILLE]);
        $routes->post($inscription.'/creneaux', [InscriptionsController::class, 'creerCreneau'], ['nom' => 'sco.creneaux.creer'] + $creer);
        $routes->get($inscription.'/creneaux/{id:\d+}', [InscriptionsController::class, 'editionCreneau'], ['nom' => 'sco.creneaux.edition'] + $modifier);
        $routes->post($inscription.'/creneaux/{id:\d+}', [InscriptionsController::class, 'enregistrerCreneau'], ['nom' => 'sco.creneaux.enregistrer'] + $modifier);
        $routes->post($inscription.'/creneaux/{id:\d+}/supprimer', [InscriptionsController::class, 'supprimerCreneau'], ['nom' => 'sco.creneaux.supprimer'] + $modifier);
        $routes->post($inscription.'/fournitures/{id:\d+}/supprimer', [JourneeController::class, 'supprimerFourniture'], ['nom' => 'sco.fournitures.supprimer'] + $modifier);
        $routes->post($inscription.'/signalements/{id:\d+}/supprimer', [JourneeController::class, 'supprimerSignalement'], ['nom' => 'sco.signalements.supprimer'] + $modifier);

        $routes->get('/vie-scolaire/devoirs', [DevoirsController::class, 'liste'], ['nom' => 'sco.devoirs'] + $voir);
        $routes->get('/vie-scolaire/devoirs/nouveau', [DevoirsController::class, 'nouveau'], ['nom' => 'sco.devoirs.nouveau'] + $creer);
        $routes->post('/vie-scolaire/devoirs', [DevoirsController::class, 'creer'], ['nom' => 'sco.devoirs.creer'] + $creer);
        $routes->get('/vie-scolaire/devoirs/{id:\d+}', [DevoirsController::class, 'edition'], ['nom' => 'sco.devoirs.edition'] + $modifier);
        $routes->post('/vie-scolaire/devoirs/{id:\d+}', [DevoirsController::class, 'enregistrer'], ['nom' => 'sco.devoirs.enregistrer'] + $modifier);
        // Seule écriture ouverte au Lecteur : le contrôleur réserve « Fait » à `sco.modifier` et au compte personnel de l'enfant.
        $routes->post('/vie-scolaire/devoirs/{id:\d+}/fait', [DevoirsController::class, 'cocher'], ['nom' => 'sco.devoirs.fait'] + $voir);
        $routes->post('/vie-scolaire/devoirs/{id:\d+}/supprimer', [DevoirsController::class, 'supprimer'], ['nom' => 'sco.devoirs.supprimer'] + $modifier);

        $routes->get('/vie-scolaire/exercices', [ExercicesController::class, 'sommaire'], ['nom' => 'sco.exercices'] + $voir);
        $routes->get('/vie-scolaire/exercices/mathematiques/calcul-mental', [ExercicesController::class, 'calculMental'], ['nom' => 'sco.exercices.calcul_mental'] + $voir);

        $routes->get('/vie-scolaire/fournitures/nouvelle', [JourneeController::class, 'nouvelleFourniture'], ['nom' => 'sco.fournitures.nouvelle'] + $creer);
        $routes->post('/vie-scolaire/fournitures', [JourneeController::class, 'creerFourniture'], ['nom' => 'sco.fournitures.creer'] + $creer);
        $routes->get('/vie-scolaire/signalements/nouveau', [JourneeController::class, 'nouveauSignalement'], ['nom' => 'sco.signalements.nouveau'] + $creer);
        $routes->post('/vie-scolaire/signalements', [JourneeController::class, 'creerSignalement'], ['nom' => 'sco.signalements.creer'] + $creer);

        $sortie = '/vie-scolaire/sorties/{code:'.CodePublic::MOTIF.'}';
        $routes->get('/vie-scolaire/sorties', [SortiesController::class, 'liste'], ['nom' => 'sco.sorties'] + $voir);
        $routes->get('/vie-scolaire/sorties/nouvelle', [SortiesController::class, 'nouvelle'], ['nom' => 'sco.sorties.nouvelle'] + $creer);
        $routes->post('/vie-scolaire/sorties', [SortiesController::class, 'creer'], ['nom' => 'sco.sorties.creer'] + $creer);
        $routes->get($sortie, [SortiesController::class, 'fiche'], ['nom' => 'sco.sorties.fiche'] + $voir);
        $routes->get($sortie.'/modifier', [SortiesController::class, 'edition'], ['nom' => 'sco.sorties.edition'] + $modifier);
        $routes->post($sortie.'/modifier', [SortiesController::class, 'enregistrer'], ['nom' => 'sco.sorties.enregistrer'] + $modifier);
        $routes->post($sortie.'/accompagnement', [SortiesController::class, 'accompagnement'], ['nom' => 'sco.sorties.accompagnement'] + $modifier);
        $routes->post($sortie.'/corbeille', [SortiesController::class, 'corbeille'], ['nom' => 'sco.sorties.corbeille', 'permission' => Permissions::CORBEILLE]);
        $routes->get($sortie.'/souvenir', [SouvenirsController::class, 'edition'], ['nom' => 'sco.souvenirs.edition'] + $modifier);
        $routes->post($sortie.'/souvenir', [SouvenirsController::class, 'enregistrer'], ['nom' => 'sco.souvenirs.enregistrer'] + $modifier);
        $routes->post($sortie.'/photos', [SouvenirsController::class, 'ajouterPhotos'], ['nom' => 'sco.souvenirs.photos'] + $modifier);
        $routes->post($sortie.'/photos/{id:\d+}/retirer', [SouvenirsController::class, 'retirerPhoto'], ['nom' => 'sco.souvenirs.retirer'] + $modifier);
        $routes->get($sortie.'/photos/{id:\d+}', [SouvenirsController::class, 'photo'], ['nom' => 'sco.souvenirs.photo'] + $voir);
        $routes->get($sortie.'/photos/{id:\d+}/miniature', [SouvenirsController::class, 'miniature'], ['nom' => 'sco.souvenirs.miniature'] + $voir);
        $routes->get('/vie-scolaire/carnet', [SouvenirsController::class, 'carnet'], ['nom' => 'sco.carnet'] + $voir);

        $photo = '/vie-scolaire/photos-classe/{code:'.CodePublic::MOTIF.'}';
        $routes->get('/vie-scolaire/photos-classe', [PhotosClasseController::class, 'liste'], ['nom' => 'sco.photos_classe'] + $voir);
        $routes->get('/vie-scolaire/photos-classe/nouvelle', [PhotosClasseController::class, 'nouvelle'], ['nom' => 'sco.photos_classe.nouvelle'] + $creer);
        $routes->post('/vie-scolaire/photos-classe', [PhotosClasseController::class, 'creer'], ['nom' => 'sco.photos_classe.creer'] + $creer);
        $routes->get($photo, [PhotosClasseController::class, 'fiche'], ['nom' => 'sco.photos_classe.fiche'] + $voir);
        $routes->get($photo.'/image', [PhotosClasseController::class, 'image'], ['nom' => 'sco.photos_classe.image'] + $voir);
        $routes->get($photo.'/miniature', [PhotosClasseController::class, 'miniature'], ['nom' => 'sco.photos_classe.miniature'] + $voir);
        $routes->get($photo.'/modifier', [PhotosClasseController::class, 'edition'], ['nom' => 'sco.photos_classe.edition'] + $modifier);
        $routes->post($photo.'/modifier', [PhotosClasseController::class, 'enregistrer'], ['nom' => 'sco.photos_classe.enregistrer'] + $modifier);
        $routes->post($photo.'/corbeille', [PhotosClasseController::class, 'corbeille'], ['nom' => 'sco.photos_classe.corbeille', 'permission' => Permissions::CORBEILLE]);
        $routes->get($photo.'/reperes', [PhotosClasseController::class, 'reperes'], ['nom' => 'sco.photos_classe.reperes'] + $modifier);
        $routes->post($photo.'/reperes', [PhotosClasseController::class, 'ajouterRepere'], ['nom' => 'sco.photos_classe.reperes.ajouter'] + $modifier);
        $routes->post($photo.'/reperes/{id:\d+}', [PhotosClasseController::class, 'modifierRepere'], ['nom' => 'sco.photos_classe.reperes.modifier'] + $modifier);
        $routes->post($photo.'/reperes/{id:\d+}/retirer', [PhotosClasseController::class, 'retirerRepere'], ['nom' => 'sco.photos_classe.reperes.retirer'] + $modifier);

        $lien = '/vie-scolaire/liens/{code:'.CodePublic::MOTIF.'}';
        $routes->get('/vie-scolaire/liens', [LiensController::class, 'liste'], ['nom' => 'sco.liens'] + $voir);
        $routes->get('/vie-scolaire/liens/nouveau', [LiensController::class, 'nouveau'], ['nom' => 'sco.liens.nouveau'] + $creer);
        $routes->post('/vie-scolaire/liens', [LiensController::class, 'creer'], ['nom' => 'sco.liens.creer'] + $creer);
        $routes->get($lien, [LiensController::class, 'edition'], ['nom' => 'sco.liens.edition'] + $modifier);
        $routes->post($lien, [LiensController::class, 'enregistrer'], ['nom' => 'sco.liens.enregistrer'] + $modifier);
        $routes->post($lien.'/corbeille', [LiensController::class, 'corbeille'], ['nom' => 'sco.liens.corbeille', 'permission' => Permissions::CORBEILLE]);

        $routes->get('/vie-scolaire/enfants/{enfant:\d+}/acces', [AccesController::class, 'page'], ['nom' => 'sco.acces'] + $modifier);
        $routes->post('/vie-scolaire/enfants/{enfant:\d+}/acces', [AccesController::class, 'enregistrer'], ['nom' => 'sco.acces.enregistrer'] + $modifier);

        $routes->get('/admin/vie-scolaire', [ReglagesController::class, 'page'], ['nom' => 'sco.reglages'] + $gerer);
        $routes->post('/admin/vie-scolaire/annees', [ReglagesController::class, 'creerAnnee'], ['nom' => 'sco.annees.creer'] + $gerer);
        $routes->get('/admin/vie-scolaire/annees/{id:\d+}', [ReglagesController::class, 'editionAnnee'], ['nom' => 'sco.annees.edition'] + $gerer);
        $routes->post('/admin/vie-scolaire/annees/{id:\d+}', [ReglagesController::class, 'enregistrerAnnee'], ['nom' => 'sco.annees.enregistrer'] + $gerer);
        $routes->post('/admin/vie-scolaire/annees/{id:\d+}/supprimer', [ReglagesController::class, 'supprimerAnnee'], ['nom' => 'sco.annees.supprimer'] + $gerer);
        $routes->post('/admin/vie-scolaire/rappel', [ReglagesController::class, 'enregistrerRappel'], ['nom' => 'sco.reglages.rappel'] + $gerer);
        $routes->post('/admin/vie-scolaire/camarades', [ReglagesController::class, 'enregistrerCamarades'], ['nom' => 'sco.reglages.camarades'] + $gerer);
    }
}
