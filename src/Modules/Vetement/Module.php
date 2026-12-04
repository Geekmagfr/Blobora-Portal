<?php

declare(strict_types=1);

namespace Blobora\Modules\Vetement;

use Blobora\Core\Http\Middleware\ConsultationPubliqueMiddleware;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Modules\Vetement\Accueil\AFaireGardeRobe;
use Blobora\Modules\Vetement\Accueil\RechercheGardeRobe;
use Blobora\Modules\Vetement\Accueil\TuileGardeRobe;
use Blobora\Modules\Vetement\Demo\JeuDemoVetement;
use Blobora\Modules\Vetement\Domain\CodePublic;
use Blobora\Modules\Vetement\Http\AccueilController;
use Blobora\Modules\Vetement\Http\ApiController;
use Blobora\Modules\Vetement\Http\DemandesController;
use Blobora\Modules\Vetement\Http\PartageController;
use Blobora\Modules\Vetement\Http\PretsController;
use Blobora\Modules\Vetement\Http\PublicController;
use Blobora\Modules\Vetement\Http\ReglagesController;
use Blobora\Modules\Vetement\Http\RegroupementsController;
use Blobora\Modules\Vetement\Http\VetementsController;
use Blobora\Modules\Vetement\Service\CataloguePublic;
use Blobora\Modules\Vetement\Service\CorbeilleVetements;
use Blobora\Modules\Vetement\Taches\RappelsPrets;

/**
 * Module Vêtement — « Blobora: vêtement » (modules/vetement/SPECIFICATION.md) :
 * reprise de l'application Garde-Robe. Vêtements des enfants entre plusieurs
 * foyers, prêts, demandes, ensembles et lots, liens courts et QR codes.
 */
final class Module extends ModuleAbstrait
{
    public const ID = 'vetement';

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
        return ['libelle' => 'vetement.espace.libelle', 'libelle_court' => 'vetement.espace.court', 'ordre' => 25, 'route' => 'vetement.accueil'];
    }

    public function menu(): array
    {
        return [
            ['libelle' => 'vetement.navigation.accueil', 'route' => 'vetement.accueil', 'permission' => Permissions::CONSULTER, 'ordre' => 24],
            ['libelle' => 'vetement.navigation.vetements', 'route' => 'vetement.vetements', 'permission' => Permissions::CONSULTER, 'ordre' => 25],
            ['libelle' => 'vetement.navigation.prets', 'route' => 'vetement.prets', 'permission' => Permissions::CONSULTER, 'ordre' => 26],
            ['libelle' => 'vetement.navigation.demandes', 'route' => 'vetement.demandes', 'permission' => Permissions::DEMANDER, 'ordre' => 27],
            ['libelle' => 'vetement.navigation.ensembles', 'route' => 'vetement.ensembles', 'permission' => Permissions::CONSULTER, 'ordre' => 28],
            ['libelle' => 'vetement.navigation.lots', 'route' => 'vetement.lots', 'permission' => Permissions::CONSULTER, 'ordre' => 29],
            ['libelle' => 'vetement.navigation.reglages', 'route' => 'vetement.reglages', 'permission' => Permissions::GERER, 'ordre' => 25,
                'section' => 'administration', 'resume' => 'vetement.navigation.reglages_resume', 'prefixe' => '/admin/garde-robe'],
        ];
    }

    public function tuiles(Container $conteneur): array
    {
        return [$conteneur->get(TuileGardeRobe::class)];
    }

    public function aFaire(Container $conteneur): array
    {
        return [$conteneur->get(AFaireGardeRobe::class)];
    }

    public function actionsRapides(): array
    {
        return [
            ['libelle' => 'vetement.actions_rapides.vetement', 'route' => 'vetement.vetements.nouveau', 'permission' => Permissions::CREER, 'ordre' => 15],
            ['libelle' => 'vetement.actions_rapides.pret', 'route' => 'vetement.prets.nouveau', 'permission' => Permissions::PRETER, 'ordre' => 16],
        ];
    }

    public function recherches(Container $conteneur): array
    {
        return [$conteneur->get(RechercheGardeRobe::class)];
    }

    public function taches(Container $conteneur): array
    {
        return [$conteneur->get(RappelsPrets::class)];
    }

    public function corbeilles(Container $conteneur): array
    {
        return [$conteneur->get(CorbeilleVetements::class)];
    }

    public function jeuxDemo(Container $conteneur): array
    {
        return [$conteneur->get(JeuDemoVetement::class)];
    }

    public function publications(Container $conteneur): array
    {
        return [$conteneur->get(CataloguePublic::class)];
    }

    public function routes(RouteCollection $routes): void
    {
        $code = '{code:'.CodePublic::MOTIF.'}';
        $voir = ['permission' => Permissions::CONSULTER];
        $creer = ['permission' => Permissions::CREER];
        $modifier = ['permission' => Permissions::MODIFIER];
        $preter = ['permission' => Permissions::PRETER];
        $demander = ['permission' => Permissions::DEMANDER];
        $gerer = ['permission' => Permissions::GERER];

        $routes->get('/garde-robe', [AccueilController::class, 'page'], ['nom' => 'vetement.accueil'] + $voir);

        // Vêtements.
        $vetement = '/garde-robe/vetements/'.$code;
        $routes->get('/garde-robe/vetements', [VetementsController::class, 'liste'], ['nom' => 'vetement.vetements'] + $voir);
        $routes->get('/garde-robe/vetements/nouveau', [VetementsController::class, 'nouveau'], ['nom' => 'vetement.vetements.nouveau'] + $creer);
        $routes->post('/garde-robe/vetements', [VetementsController::class, 'creer'], ['nom' => 'vetement.vetements.creer'] + $creer);
        $routes->get($vetement, [VetementsController::class, 'fiche'], ['nom' => 'vetement.vetements.fiche'] + $voir);
        $routes->get($vetement.'/historique', [VetementsController::class, 'historique'], ['nom' => 'vetement.vetements.historique'] + $voir);
        $routes->get($vetement.'/modifier', [VetementsController::class, 'edition'], ['nom' => 'vetement.vetements.edition'] + $modifier);
        $routes->post($vetement, [VetementsController::class, 'enregistrer'], ['nom' => 'vetement.vetements.enregistrer'] + $modifier);
        $routes->post($vetement.'/photo/retirer', [VetementsController::class, 'retirerPhoto'], ['nom' => 'vetement.vetements.photo_retirer'] + $modifier);
        $routes->post($vetement.'/perdu', [VetementsController::class, 'perdu'], ['nom' => 'vetement.vetements.perdu', 'permission' => Permissions::PERTE]);
        $routes->post($vetement.'/retrouve', [VetementsController::class, 'retrouve'], ['nom' => 'vetement.vetements.retrouve', 'permission' => Permissions::PERTE]);
        $routes->post($vetement.'/archiver', [VetementsController::class, 'archiver'], ['nom' => 'vetement.vetements.archiver', 'permission' => Permissions::ARCHIVER]);
        $routes->post($vetement.'/desarchiver', [VetementsController::class, 'desarchiver'], ['nom' => 'vetement.vetements.desarchiver', 'permission' => Permissions::ARCHIVER]);
        $routes->post($vetement.'/corbeille', [VetementsController::class, 'corbeille'], ['nom' => 'vetement.vetements.corbeille', 'permission' => Permissions::CORBEILLE]);
        $routes->get($vetement.'/etiquette', [PartageController::class, 'etiquetteVetement'], ['nom' => 'vetement.vetements.etiquette'] + $voir);

        // Prêts.
        $lot = '/garde-robe/prets/'.$code;
        $routes->get('/garde-robe/prets', [PretsController::class, 'liste'], ['nom' => 'vetement.prets'] + $voir);
        $routes->get('/garde-robe/prets/nouveau', [PretsController::class, 'nouveau'], ['nom' => 'vetement.prets.nouveau'] + $preter);
        $routes->post('/garde-robe/prets', [PretsController::class, 'creer'], ['nom' => 'vetement.prets.creer'] + $preter);
        $routes->get($lot, [PretsController::class, 'lot'], ['nom' => 'vetement.prets.lot'] + $voir);
        foreach (['rendre', 'signaler', 'refuser'] as $action) {
            $routes->post($lot.'/'.$action, [PretsController::class, $action], ['nom' => 'vetement.prets.'.$action] + $preter);
        }

        // Demandes entre foyers.
        $demande = '/garde-robe/demandes/'.$code;
        $routes->get('/garde-robe/demandes', [DemandesController::class, 'liste'], ['nom' => 'vetement.demandes'] + $demander);
        $routes->get('/garde-robe/demandes/nouvelle', [DemandesController::class, 'nouvelle'], ['nom' => 'vetement.demandes.nouvelle'] + $demander);
        $routes->post('/garde-robe/demandes', [DemandesController::class, 'creer'], ['nom' => 'vetement.demandes.creer'] + $demander);
        $routes->get($demande, [DemandesController::class, 'fiche'], ['nom' => 'vetement.demandes.fiche'] + $demander);
        foreach (['accepter', 'refuser', 'apporter', 'annuler'] as $action) {
            $routes->post($demande.'/'.$action, [DemandesController::class, $action], ['nom' => 'vetement.demandes.'.$action] + $demander);
        }

        // Ensembles et lots.
        $routes->get('/garde-robe/regrouper', [RegroupementsController::class, 'composer'], ['nom' => 'vetement.regrouper'] + $modifier);
        $routes->post('/garde-robe/regrouper', [RegroupementsController::class, 'rattacher'], ['nom' => 'vetement.regrouper.rattacher'] + $modifier);
        foreach (['ensembles', 'lots'] as $pluriel) {
            $base = '/garde-robe/'.$pluriel;
            $fiche = $base.'/'.$code;
            $routes->get($base, [RegroupementsController::class, 'liste'], ['nom' => 'vetement.'.$pluriel] + $voir);
            $routes->get($base.'/nouveau', [RegroupementsController::class, 'nouveau'], ['nom' => 'vetement.'.$pluriel.'.nouveau'] + $modifier);
            $routes->post($base, [RegroupementsController::class, 'creer'], ['nom' => 'vetement.'.$pluriel.'.creer'] + $modifier);
            $routes->get($fiche, [RegroupementsController::class, 'fiche'], ['nom' => 'vetement.'.$pluriel.'.fiche'] + $voir);
            $routes->get($fiche.'/modifier', [RegroupementsController::class, 'edition'], ['nom' => 'vetement.'.$pluriel.'.edition'] + $modifier);
            $routes->post($fiche, [RegroupementsController::class, 'enregistrer'], ['nom' => 'vetement.'.$pluriel.'.enregistrer'] + $modifier);
            $routes->post($fiche.'/retirer', [RegroupementsController::class, 'retirer'], ['nom' => 'vetement.'.$pluriel.'.retirer'] + $modifier);
            $routes->post($fiche.'/archiver', [RegroupementsController::class, 'archiver'], ['nom' => 'vetement.'.$pluriel.'.archiver', 'permission' => Permissions::ARCHIVER]);
            $routes->post($fiche.'/desarchiver', [RegroupementsController::class, 'desarchiver'], ['nom' => 'vetement.'.$pluriel.'.desarchiver', 'permission' => Permissions::ARCHIVER]);
            $routes->get($fiche.'/etiquette', [PartageController::class, 'etiquetteRegroupement'], ['nom' => 'vetement.'.$pluriel.'.etiquette'] + $voir);
        }
        $routes->post('/garde-robe/lots/'.$code.'/deplacer', [RegroupementsController::class, 'deplacer'], ['nom' => 'vetement.lots.deplacer'] + $modifier);

        // Liens courts (QR codes) : la page décide selon la connexion et la consultation publique.
        $court = ['public' => true];
        $routes->get('/v/'.$code, [PartageController::class, 'courtVetement'], ['nom' => 'vetement.court.vetement'] + $court);
        $routes->get('/e/'.$code, [PartageController::class, 'courtEnsemble'], ['nom' => 'vetement.court.ensemble'] + $court);
        $routes->get('/l/'.$code, [PartageController::class, 'courtLot'], ['nom' => 'vetement.court.lot'] + $court);

        // Consultation publique (ADR 0020) : ouverte ou fermée par le réglage de l'administrateur.
        $public = ['public' => true, 'middlewares' => [ConsultationPubliqueMiddleware::class]];
        $routes->get('/public/garde-robe', [PublicController::class, 'liste'], ['nom' => 'vetement.public'] + $public);
        $routes->get('/public/garde-robe/vetements/'.$code, [PublicController::class, 'fiche'], ['nom' => 'vetement.public.fiche'] + $public);
        $routes->get('/public/garde-robe/{type:ensembles|lots}', [PublicController::class, 'regroupements'], ['nom' => 'vetement.public.regroupements'] + $public);
        $routes->get('/public/garde-robe/{type:ensembles|lots}/'.$code, [PublicController::class, 'regroupement'], ['nom' => 'vetement.public.regroupement'] + $public);
        $routes->get('/public/garde-robe/vetements/'.$code.'/photo', [PublicController::class, 'photoVetement'], ['nom' => 'vetement.public.photo'] + $public);
        $routes->get('/public/garde-robe/vetements/'.$code.'/miniature', [PublicController::class, 'miniatureVetement'], ['nom' => 'vetement.public.miniature'] + $public);
        $routes->get('/public/garde-robe/{type:ensembles|lots}/'.$code.'/photo', [PublicController::class, 'photoRegroupement'], ['nom' => 'vetement.public.regroupement.photo'] + $public);
        $routes->get('/public/garde-robe/{type:ensembles|lots}/'.$code.'/miniature', [PublicController::class, 'miniatureRegroupement'], ['nom' => 'vetement.public.regroupement.miniature'] + $public);

        // API en lecture, pour les comptes connectés.
        $routes->get('/api/v1/vetements', [ApiController::class, 'vetements'], ['nom' => 'vetement.api.vetements'] + $voir);
        $routes->get('/api/v1/vetements/'.$code, [ApiController::class, 'vetement'], ['nom' => 'vetement.api.vetement'] + $voir);
        $routes->get('/api/v1/{type:ensembles|lots}', [ApiController::class, 'regroupements'], ['nom' => 'vetement.api.regroupements'] + $voir);
        $routes->get('/api/v1/{type:ensembles|lots}/'.$code, [ApiController::class, 'regroupement'], ['nom' => 'vetement.api.regroupement'] + $voir);

        // Réglages : foyers, enfants, listes.
        $routes->get('/admin/garde-robe', [ReglagesController::class, 'page'], ['nom' => 'vetement.reglages'] + $gerer);
        $routes->post('/admin/garde-robe/foyers', [ReglagesController::class, 'inscrireFoyer'], ['nom' => 'vetement.reglages.foyers.inscrire'] + $gerer);
        $routes->post('/admin/garde-robe/foyers/{id:\d+}', [ReglagesController::class, 'modifierFoyer'], ['nom' => 'vetement.reglages.foyers.modifier'] + $gerer);
        $routes->get('/admin/garde-robe/enfants/nouveau', [ReglagesController::class, 'nouvelEnfant'], ['nom' => 'vetement.reglages.enfants.nouveau'] + $gerer);
        $routes->post('/admin/garde-robe/enfants', [ReglagesController::class, 'creerEnfant'], ['nom' => 'vetement.reglages.enfants.creer'] + $gerer);
        $routes->get('/admin/garde-robe/enfants/{id:\d+}', [ReglagesController::class, 'enfant'], ['nom' => 'vetement.reglages.enfants.fiche'] + $gerer);
        $routes->post('/admin/garde-robe/enfants/{id:\d+}', [ReglagesController::class, 'enregistrerEnfant'], ['nom' => 'vetement.reglages.enfants.enregistrer'] + $gerer);
        $routes->get('/admin/garde-robe/listes/{liste:categorie|taille|age|marque|couleur|etat}', [ReglagesController::class, 'liste'], ['nom' => 'vetement.reglages.liste'] + $gerer);
        $routes->post('/admin/garde-robe/listes/{liste:categorie|taille|age|marque|couleur|etat}', [ReglagesController::class, 'ajouterValeurs'], ['nom' => 'vetement.reglages.liste.ajouter'] + $gerer);
        $routes->post('/admin/garde-robe/valeurs/{id:\d+}', [ReglagesController::class, 'modifierValeur'], ['nom' => 'vetement.reglages.valeur.modifier'] + $gerer);
        foreach (['monter', 'descendre', 'supprimer'] as $action) {
            $routes->post('/admin/garde-robe/valeurs/{id:\d+}/'.$action, [ReglagesController::class, $action.'Valeur'], ['nom' => 'vetement.reglages.valeur.'.$action] + $gerer);
        }
    }
}
