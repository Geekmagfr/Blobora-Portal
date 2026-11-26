<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock;

use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Http\Middleware\ConsultationPubliqueMiddleware;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Module\ModuleAbstrait;
use PortailAsso\Modules\Stock\Accueil\AFaireStock;
use PortailAsso\Modules\Stock\Accueil\RechercheStock;
use PortailAsso\Modules\Stock\Accueil\TuileStock;
use PortailAsso\Modules\Stock\Console\FixturesObjets;
use PortailAsso\Modules\Stock\Console\IndexerChamps;
use PortailAsso\Modules\Stock\Console\RecalculerQuantites;
use PortailAsso\Modules\Stock\Console\VerifierDisponibilites;
use PortailAsso\Modules\Stock\Demo\JeuDemoStock;
use PortailAsso\Modules\Stock\Domain\ActionConfie;
use PortailAsso\Modules\Stock\Http\Api\PublicApiController;
use PortailAsso\Modules\Stock\Http\ArticlesController;
use PortailAsso\Modules\Stock\Http\ConfiesController;
use PortailAsso\Modules\Stock\Http\ExportController;
use PortailAsso\Modules\Stock\Http\InterventionsController;
use PortailAsso\Modules\Stock\Http\InventairesController;
use PortailAsso\Modules\Stock\Http\LieuxController;
use PortailAsso\Modules\Stock\Http\ObjetsController;
use PortailAsso\Modules\Stock\Http\PhotosObjetController;
use PortailAsso\Modules\Stock\Http\PretsController;
use PortailAsso\Modules\Stock\Http\PublicController;
use PortailAsso\Modules\Stock\Http\ReferentielsController;
use PortailAsso\Modules\Stock\Http\RegroupementsController;
use PortailAsso\Modules\Stock\Http\SortiesController;
use PortailAsso\Modules\Stock\Http\StatistiquesController;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Infrastructure\CiblesChampsStock;
use PortailAsso\Modules\Stock\Infrastructure\InterventionDepot;
use PortailAsso\Modules\Stock\Infrastructure\LiensTiersStock;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\PretDepot;
use PortailAsso\Modules\Stock\Infrastructure\ReferencesListesStock;
use PortailAsso\Modules\Stock\Infrastructure\TableauDeBordDepot;
use PortailAsso\Modules\Stock\Maintenance\ControleDisponibilites;
use PortailAsso\Modules\Stock\Maintenance\ControlePhotosSansFiche;
use PortailAsso\Modules\Stock\Maintenance\ControleQuantites;
use PortailAsso\Modules\Stock\Service\Corbeille\CorbeilleArticles;
use PortailAsso\Modules\Stock\Service\Corbeille\CorbeilleObjets;
use PortailAsso\Modules\Stock\Service\Corbeille\CorbeilleRegroupements;
use PortailAsso\Modules\Stock\Service\PublicationObjets;
use PortailAsso\Modules\Stock\Widget\WidgetArticles;
use PortailAsso\Modules\Stock\Widget\WidgetInterventions;
use PortailAsso\Modules\Stock\Widget\WidgetPrets;
use PortailAsso\Modules\Stock\Widget\WidgetStock;

/**
 * Module Stock : vélos, accessoires, pièces, prêts, interventions, atelier
 * (SPECIFICATION.md §4–§6, §9–§14). Phase 5 : référentiels ; phase 6 : objets.
 */
final class Module extends ModuleAbstrait
{
    /** Événement diffusé à l'enregistrement d'un objet confié (SPECIFICATION.md §17.3). */
    public const EVENEMENT_OBJET_CONFIE = 'stock.objet.confie';

    public function evenements(): array
    {
        return [self::EVENEMENT_OBJET_CONFIE => ['libelle' => 'stock.evenements.objet_confie.libelle', 'message' => 'stock.evenements.objet_confie.message']];
    }

    public const ID = 'stock';

    public function id(): string
    {
        return self::ID;
    }

    public function libelle(): string
    {
        return 'stock.module.nom';
    }

    public function version(): string
    {
        return '1.3.0';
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
        return ['libelle' => 'stock.espace.libelle', 'libelle_court' => 'stock.espace.court', 'icone' => '🚲', 'ordre' => 20];
    }

    public function menu(): array
    {
        return [
            ['libelle' => 'stock.navigation.objets', 'route' => 'stock.objets', 'permission' => Permissions::OBJET_CONSULTER, 'ordre' => 20],
            ['libelle' => 'stock.navigation.articles', 'route' => 'stock.articles', 'permission' => Permissions::ARTICLE_CONSULTER, 'ordre' => 22],
            ['libelle' => 'stock.navigation.prets', 'route' => 'stock.prets', 'permission' => Permissions::PRET_CONSULTER, 'ordre' => 25],
            ['libelle' => 'stock.navigation.regroupements', 'route' => 'stock.regroupements', 'permission' => Permissions::REGROUPEMENT_CONSULTER, 'ordre' => 27],
            ['libelle' => 'stock.navigation.inventaires', 'route' => 'stock.inventaires', 'permission' => Permissions::INVENTAIRE_POINTER, 'ordre' => 35],
            ['libelle' => 'stock.navigation.atelier', 'route' => 'stock.atelier', 'permission' => Permissions::INTERVENTION_CONSULTER, 'ordre' => 26],
            ['libelle' => 'stock.navigation.statistiques', 'route' => 'stock.statistiques', 'permission' => Permissions::STATISTIQUES_CONSULTER, 'ordre' => 45],
            ['libelle' => 'stock.navigation.referentiels', 'route' => 'stock.referentiels', 'permission' => Permissions::REFERENTIELS_GERER, 'ordre' => 50,
                'section' => 'administration', 'icone' => '🗂', 'resume' => 'stock.navigation.referentiels_resume', 'prefixe' => '/stock/'],
        ];
    }

    public function tuiles(Container $conteneur): array
    {
        return [new TuileStock($conteneur->get(TableauDeBordDepot::class), $conteneur->get(PretDepot::class), $conteneur->get(Policy::class))];
    }

    public function aFaire(Container $conteneur): array
    {
        return AFaireStock::toutes($conteneur->get(PretDepot::class), $conteneur->get(InterventionDepot::class), $conteneur->get(ArticleDepot::class),
            $conteneur->get(ObjetDepot::class), $conteneur->get(Policy::class));
    }

    public function actionsRapides(): array
    {
        return [
            ['libelle' => 'stock.actions_rapides.objet', 'route' => 'stock.objets.nouveau', 'icone' => '➕', 'ordre' => 10],
            ['libelle' => 'stock.actions_rapides.pret', 'route' => 'stock.prets.nouveau', 'icone' => '↗', 'ordre' => 20],
        ];
    }

    public function recherches(Container $conteneur): array
    {
        return RechercheStock::toutes($conteneur->get(ObjetDepot::class), $conteneur->get(ArticleDepot::class));
    }

    public function widgets(Container $conteneur): array
    {
        return [...WidgetStock::tous($conteneur->get(TableauDeBordDepot::class)), new WidgetPrets($conteneur->get(PretDepot::class)),
            new WidgetInterventions($conteneur->get(InterventionDepot::class)), new WidgetArticles($conteneur->get(ArticleDepot::class))];
    }

    public function liensTiers(Container $conteneur): array
    {
        return [new LiensTiersStock($conteneur->get(Connexion::class))];
    }

    public function commandes(Container $conteneur): array
    {
        return [$conteneur->get(FixturesObjets::class), $conteneur->get(RecalculerQuantites::class), $conteneur->get(VerifierDisponibilites::class), $conteneur->get(IndexerChamps::class)];
    }

    public function ciblesChamps(Container $conteneur): array
    {
        $cibles = $conteneur->get(CiblesChampsStock::class);

        return [$cibles->objets(), $cibles->articles()];
    }

    public function corbeilles(Container $conteneur): array
    {
        return [$conteneur->get(CorbeilleObjets::class), $conteneur->get(CorbeilleArticles::class), $conteneur->get(CorbeilleRegroupements::class)];
    }

    public function controles(Container $conteneur): array
    {
        return [
            $conteneur->get(ControleDisponibilites::class),
            $conteneur->get(ControleQuantites::class),
            $conteneur->get(ControlePhotosSansFiche::class),
        ];
    }

    public function jeuxDemo(Container $conteneur): array
    {
        return [$conteneur->get(JeuDemoStock::class)];
    }

    public function publications(Container $conteneur): array
    {
        return [$conteneur->get(PublicationObjets::class)];
    }

    public function referencesListes(Container $conteneur): array
    {
        return [new ReferencesListesStock($conteneur->get(Connexion::class))];
    }

    public function routes(RouteCollection $routes): void
    {
        $consulter = ['permission' => Permissions::OBJET_CONSULTER];
        $objet = '/objets/{code:[A-Za-z][A-Za-z0-9]{1,9}-\d{6}}';

        // Consultation publique (SPECIFICATION.md §18, ADR 0020) : routes sans connexion, ouvertes
        // ou fermées par ConsultationPubliqueMiddleware selon le réglage de l'administrateur.
        $public = ['public' => true, 'middlewares' => [ConsultationPubliqueMiddleware::class]];
        $objetPublic = '/public/objets/{code:[A-Z][A-Z0-9]{1,9}-\d{6}}';
        $photoPublique = $objetPublic.'/photos/{uuid:[a-f0-9-]{36}}';
        $routes->get('/public/objets', [PublicController::class, 'liste'], ['nom' => 'stock.public.objets'] + $public);
        $routes->get($objetPublic, [PublicController::class, 'fiche'], ['nom' => 'stock.public.objet'] + $public);
        $routes->get($photoPublique, [PublicController::class, 'photo'], ['nom' => 'stock.public.photo'] + $public);
        $routes->get($photoPublique.'/miniature', [PublicController::class, 'miniature'], ['nom' => 'stock.public.miniature'] + $public);
        $routes->get('/api/v1/public/objets', [PublicApiController::class, 'objets'], ['nom' => 'stock.api.public.objets'] + $public);
        $routes->get('/api/v1/public/objets/{code:[A-Z][A-Z0-9]{1,9}-\d{6}}', [PublicApiController::class, 'objet'], ['nom' => 'stock.api.public.objet'] + $public);
        $routes->get('/api/v1/public/categories', [PublicApiController::class, 'categories'], ['nom' => 'stock.api.public.categories'] + $public);
        $photo = $objet.'/photos/{photo:\d+}';
        $routes->get('/objets', [ObjetsController::class, 'liste'], ['nom' => 'stock.objets'] + $consulter);
        $routes->get('/objets/export', [ExportController::class, 'objets'], ['nom' => 'stock.objets.export', 'permission' => Permissions::OBJET_EXPORTER]);
        $routes->get('/objets/nouveau', [ObjetsController::class, 'nouveau'], ['nom' => 'stock.objets.nouveau', 'permission' => Permissions::OBJET_CREER]);
        $routes->post('/objets', [ObjetsController::class, 'creer'], ['nom' => 'stock.objets.creer', 'permission' => Permissions::OBJET_CREER]);
        $routes->get($objet, [ObjetsController::class, 'fiche'], ['nom' => 'stock.objets.fiche'] + $consulter);
        $routes->get($objet.'/historique', [ObjetsController::class, 'historique'], ['nom' => 'stock.objets.historique'] + $consulter);
        $routes->get($objet.'/modifier', [ObjetsController::class, 'edition'], ['nom' => 'stock.objets.edition', 'permission' => Permissions::OBJET_MODIFIER]);
        $routes->post($objet, [ObjetsController::class, 'enregistrer'], ['nom' => 'stock.objets.enregistrer', 'permission' => Permissions::OBJET_MODIFIER]);
        $routes->post($objet.'/corbeille', [ObjetsController::class, 'corbeille'], ['nom' => 'stock.objets.corbeille', 'permission' => Permissions::OBJET_MODIFIER]);
        $routes->get($objet.'/deplacer', [ObjetsController::class, 'formulaireDeplacer'], ['nom' => 'stock.objets.deplacer_formulaire', 'permission' => Permissions::OBJET_DEPLACER]);
        $routes->post($objet.'/deplacer', [ObjetsController::class, 'deplacer'], ['nom' => 'stock.objets.deplacer', 'permission' => Permissions::OBJET_DEPLACER]);
        $sortie = ['permission' => Permissions::SORTIE_GERER];
        $routes->get($objet.'/sortie', [SortiesController::class, 'formulaire'], ['nom' => 'stock.sorties.formulaire'] + $sortie);
        $routes->post($objet.'/sortie', [SortiesController::class, 'sortir'], ['nom' => 'stock.sorties.sortir'] + $sortie);
        $routes->post($objet.'/sortie/annuler', [SortiesController::class, 'annuler'], ['nom' => 'stock.sorties.annuler'] + $sortie);
        $actionsConfie = implode('|', array_map(static fn (ActionConfie $a): string => $a->value, ActionConfie::cases()));
        $routes->post($objet.'/confie/{action:'.$actionsConfie.'}', [ConfiesController::class, 'avancer'], ['nom' => 'stock.confies.avancer', 'permission' => Permissions::CONFIE_GERER]);
        $routes->post($objet.'/don/proposer', [ConfiesController::class, 'proposerDon'], ['nom' => 'stock.confies.don_proposer', 'permission' => Permissions::CONFIE_GERER]);
        $routes->post($objet.'/don/retirer', [ConfiesController::class, 'retirerProposition'], ['nom' => 'stock.confies.don_retirer', 'permission' => Permissions::CONFIE_GERER]);
        $routes->post($objet.'/don/accepter', [ConfiesController::class, 'accepterDon'], ['nom' => 'stock.confies.don_accepter', 'permission' => Permissions::CONFIE_DON]);
        $routes->post($objet.'/don/refuser', [ConfiesController::class, 'refuserDon'], ['nom' => 'stock.confies.don_refuser', 'permission' => Permissions::CONFIE_DON]);
        $regroupement = '/regroupements/{code:(?:ENS|LOT)-\\d{6}}';
        $voirRegroupements = ['permission' => Permissions::REGROUPEMENT_CONSULTER];
        $gererRegroupements = ['permission' => Permissions::REGROUPEMENT_GERER];
        $routes->get('/regroupements', [RegroupementsController::class, 'liste'], ['nom' => 'stock.regroupements'] + $voirRegroupements);
        $routes->get('/regroupements/nouveau', [RegroupementsController::class, 'nouveau'], ['nom' => 'stock.regroupements.nouveau'] + $gererRegroupements);
        $routes->post('/regroupements', [RegroupementsController::class, 'creer'], ['nom' => 'stock.regroupements.creer'] + $gererRegroupements);
        $routes->get($regroupement, [RegroupementsController::class, 'fiche'], ['nom' => 'stock.regroupements.fiche'] + $voirRegroupements);
        $routes->get($regroupement.'/etiquettes', [RegroupementsController::class, 'etiquettes'], ['nom' => 'stock.regroupements.etiquettes'] + $voirRegroupements);
        $routes->get($regroupement.'/modifier', [RegroupementsController::class, 'edition'], ['nom' => 'stock.regroupements.edition'] + $gererRegroupements);
        $routes->post($regroupement, [RegroupementsController::class, 'enregistrer'], ['nom' => 'stock.regroupements.enregistrer'] + $gererRegroupements);
        $routes->post($regroupement.'/objets', [RegroupementsController::class, 'ajouter'], ['nom' => 'stock.regroupements.ajouter'] + $gererRegroupements);
        $routes->post($regroupement.'/objets/{objet:[A-Z][A-Z0-9]{1,9}-\\d{6}}/retirer', [RegroupementsController::class, 'retirer'], ['nom' => 'stock.regroupements.retirer'] + $gererRegroupements);
        foreach (['clore', 'rouvrir', 'corbeille'] as $action) {
            $routes->post($regroupement.'/'.$action, [RegroupementsController::class, $action], ['nom' => 'stock.regroupements.'.$action] + $gererRegroupements);
        }
        $routes->post($objet.'/regroupements', [RegroupementsController::class, 'ajouterDepuisObjet'], ['nom' => 'stock.regroupements.ajouter_objet'] + $gererRegroupements);
        $routes->get($objet.'/etiquette', [RegroupementsController::class, 'etiquetteObjet'], ['nom' => 'stock.objets.etiquette'] + $consulter);

        $statistiques = ['permission' => Permissions::STATISTIQUES_CONSULTER];
        $routes->get('/statistiques', [StatistiquesController::class, 'page'], ['nom' => 'stock.statistiques'] + $statistiques);
        $routes->get('/statistiques.csv', [StatistiquesController::class, 'csv'], ['nom' => 'stock.statistiques.csv'] + $statistiques);
        $inventaire = '/inventaires/{id:\\d+}';
        $pointer = ['permission' => Permissions::INVENTAIRE_POINTER];
        $cloturer = ['permission' => Permissions::INVENTAIRE_CLOTURER];
        $routes->get('/inventaires', [InventairesController::class, 'liste'], ['nom' => 'stock.inventaires'] + $pointer);
        $routes->post('/inventaires', [InventairesController::class, 'ouvrir'], ['nom' => 'stock.inventaires.ouvrir'] + $pointer);
        $routes->get($inventaire, [InventairesController::class, 'fiche'], ['nom' => 'stock.inventaires.fiche'] + $pointer);
        $routes->post($inventaire.'/pointer', [InventairesController::class, 'pointer'], ['nom' => 'stock.inventaires.pointer'] + $pointer);
        $routes->post($inventaire.'/objets/{objet:\\d+}/depointer', [InventairesController::class, 'depointer'], ['nom' => 'stock.inventaires.depointer'] + $pointer);
        $routes->post($inventaire.'/compter', [InventairesController::class, 'compter'], ['nom' => 'stock.inventaires.compter'] + $pointer);
        $routes->get($inventaire.'/cloture', [InventairesController::class, 'cloture'], ['nom' => 'stock.inventaires.cloture'] + $cloturer);
        $routes->post($inventaire.'/cloturer', [InventairesController::class, 'cloturer'], ['nom' => 'stock.inventaires.cloturer'] + $cloturer);
        $routes->post($inventaire.'/annuler', [InventairesController::class, 'annuler'], ['nom' => 'stock.inventaires.annuler'] + $cloturer);

        $article = '/articles/{code:[Aa][Rr][Tt]-\\d{6}}';
        $gererArticles = ['permission' => Permissions::ARTICLE_GERER];
        $routes->get('/articles', [ArticlesController::class, 'liste'], ['nom' => 'stock.articles', 'permission' => Permissions::ARTICLE_CONSULTER]);
        $routes->get('/articles/nouveau', [ArticlesController::class, 'nouveau'], ['nom' => 'stock.articles.nouveau'] + $gererArticles);
        $routes->post('/articles', [ArticlesController::class, 'creer'], ['nom' => 'stock.articles.creer'] + $gererArticles);
        $routes->get($article, [ArticlesController::class, 'fiche'], ['nom' => 'stock.articles.fiche', 'permission' => Permissions::ARTICLE_CONSULTER]);
        $routes->get($article.'/modifier', [ArticlesController::class, 'edition'], ['nom' => 'stock.articles.edition'] + $gererArticles);
        $routes->post($article, [ArticlesController::class, 'enregistrer'], ['nom' => 'stock.articles.enregistrer'] + $gererArticles);
        $routes->post($article.'/corbeille', [ArticlesController::class, 'corbeille'], ['nom' => 'stock.articles.corbeille'] + $gererArticles);
        $routes->post($article.'/mouvements/{type:entree|sortie|ajustement|transfert}', [ArticlesController::class, 'mouvement'], ['nom' => 'stock.articles.mouvement'] + $gererArticles);
        $routes->get($objet.'/pieces/recuperer', [ArticlesController::class, 'recuperation'], ['nom' => 'stock.articles.recuperation'] + $gererArticles);
        $routes->post($objet.'/pieces', [ArticlesController::class, 'recuperer'], ['nom' => 'stock.articles.recuperer'] + $gererArticles);
        $routes->post('/interventions/{id:\\d+}/pieces', [ArticlesController::class, 'consommer'], ['nom' => 'stock.articles.consommer'] + $gererArticles);
        $routes->post('/interventions/{id:\\d+}/pieces/{piece:\\d+}/retirer', [ArticlesController::class, 'retirerPiece'], ['nom' => 'stock.articles.retirer_piece'] + $gererArticles);
        $intervention = '/interventions/{id:\\d+}';
        $routes->get('/atelier', [InterventionsController::class, 'atelier'], ['nom' => 'stock.atelier', 'permission' => Permissions::INTERVENTION_CONSULTER]);
        $routes->get($objet.'/interventions/nouvelle', [InterventionsController::class, 'nouvelle'], ['nom' => 'stock.interventions.nouvelle', 'permission' => Permissions::INTERVENTION_GERER]);
        $routes->post($objet.'/interventions', [InterventionsController::class, 'creer'], ['nom' => 'stock.interventions.creer', 'permission' => Permissions::INTERVENTION_GERER]);
        $routes->get($intervention, [InterventionsController::class, 'fiche'], ['nom' => 'stock.interventions.fiche', 'permission' => Permissions::INTERVENTION_CONSULTER]);
        $routes->get($intervention.'/modifier', [InterventionsController::class, 'edition'], ['nom' => 'stock.interventions.edition', 'permission' => Permissions::INTERVENTION_GERER]);
        $routes->post($intervention, [InterventionsController::class, 'enregistrer'], ['nom' => 'stock.interventions.enregistrer', 'permission' => Permissions::INTERVENTION_GERER]);
        foreach (['prendre', 'cloturer', 'annuler'] as $action) {
            $routes->post($intervention.'/'.$action, [InterventionsController::class, $action], ['nom' => 'stock.interventions.'.$action, 'permission' => Permissions::INTERVENTION_GERER]);
        }
        $pret = '/prets/{id:\\d+}';
        $routes->get('/prets', [PretsController::class, 'liste'], ['nom' => 'stock.prets', 'permission' => Permissions::PRET_CONSULTER]);
        $routes->get('/prets/nouveau', [PretsController::class, 'nouveau'], ['nom' => 'stock.prets.nouveau', 'permission' => Permissions::PRET_CREER]);
        $routes->post('/prets', [PretsController::class, 'creer'], ['nom' => 'stock.prets.creer', 'permission' => Permissions::PRET_CREER]);
        $routes->get($pret, [PretsController::class, 'fiche'], ['nom' => 'stock.prets.fiche', 'permission' => Permissions::PRET_CONSULTER]);
        foreach (['remettre', 'retour', 'prolonger', 'annuler', 'caution'] as $action) {
            $routes->post($pret.'/'.$action, [PretsController::class, $action], ['nom' => 'stock.prets.'.$action, 'permission' => Permissions::PRET_CREER]);
        }
        $routes->post($objet.'/photos', [PhotosObjetController::class, 'ajouter'], ['nom' => 'stock.objets.photos.ajouter', 'permission' => Permissions::PHOTO_GERER]);
        foreach (['principale', 'monter', 'descendre', 'supprimer'] as $action) {
            $routes->post($photo.'/'.$action, [PhotosObjetController::class, $action], ['nom' => 'stock.objets.photos.'.$action, 'permission' => Permissions::PHOTO_GERER]);
        }

        $gerer = ['permission' => Permissions::REFERENTIELS_GERER];
        $famille = '/stock/familles/{famille:[a-z][a-z0-9_]{0,19}}';
        $categorie = $famille.'/categories/{id:\d+}';

        $routes->get('/stock/referentiels', [ReferentielsController::class, 'index'], ['nom' => 'stock.referentiels'] + $gerer);
        $routes->get('/stock/familles/nouvelle', [ReferentielsController::class, 'nouvelleFamille'], ['nom' => 'stock.familles.nouvelle'] + $gerer);
        $routes->post('/stock/familles', [ReferentielsController::class, 'creerFamille'], ['nom' => 'stock.familles.creer'] + $gerer);
        $routes->get($famille, [ReferentielsController::class, 'famille'], ['nom' => 'stock.familles.fiche'] + $gerer);
        $routes->post($famille, [ReferentielsController::class, 'modifierFamille'], ['nom' => 'stock.familles.modifier'] + $gerer);
        foreach (['monter', 'descendre', 'desactiver', 'reactiver'] as $action) {
            $routes->post($famille.'/'.$action, [ReferentielsController::class, $action.'Famille'], ['nom' => 'stock.familles.'.$action] + $gerer);
        }
        $routes->post($famille.'/categories', [ReferentielsController::class, 'creerCategorie'], ['nom' => 'stock.categories.creer'] + $gerer);
        $routes->get($categorie, [ReferentielsController::class, 'categorie'], ['nom' => 'stock.categories.fiche'] + $gerer);
        $routes->post($categorie, [ReferentielsController::class, 'modifierCategorie'], ['nom' => 'stock.categories.modifier'] + $gerer);
        foreach (['monter', 'descendre', 'desactiver', 'reactiver', 'supprimer'] as $action) {
            $routes->post($categorie.'/'.$action, [ReferentielsController::class, $action.'Categorie'], ['nom' => 'stock.categories.'.$action] + $gerer);
        }

        $routes->get('/stock/lieux', [LieuxController::class, 'liste'], ['nom' => 'stock.lieux'] + $gerer);
        $routes->get('/stock/lieux/nouveau', [LieuxController::class, 'nouveau'], ['nom' => 'stock.lieux.nouveau'] + $gerer);
        $routes->post('/stock/lieux', [LieuxController::class, 'creer'], ['nom' => 'stock.lieux.creer'] + $gerer);
        $routes->get('/stock/lieux/{id:\d+}', [LieuxController::class, 'fiche'], ['nom' => 'stock.lieux.fiche'] + $gerer);
        $routes->post('/stock/lieux/{id:\d+}', [LieuxController::class, 'modifier'], ['nom' => 'stock.lieux.modifier'] + $gerer);
        foreach (['desactiver', 'reactiver', 'supprimer'] as $action) {
            $routes->post('/stock/lieux/{id:\d+}/'.$action, [LieuxController::class, $action], ['nom' => 'stock.lieux.'.$action] + $gerer);
        }
    }
}
