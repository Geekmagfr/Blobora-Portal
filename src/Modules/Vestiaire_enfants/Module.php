<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants;

use Blobora\Core\Http\Middleware\ConsultationPubliqueMiddleware;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\RouteCollection;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Modules\Vestiaire_enfants\Accueil\AFaireVestiaire;
use Blobora\Modules\Vestiaire_enfants\Accueil\RechercheVestiaire;
use Blobora\Modules\Vestiaire_enfants\Accueil\TuileVestiaire;
use Blobora\Modules\Vestiaire_enfants\Console\ReprendreEnfants;
use Blobora\Modules\Vestiaire_enfants\Demo\JeuDemoVetement;
use Blobora\Modules\Vestiaire_enfants\Domain\CodePublic;
use Blobora\Modules\Vestiaire_enfants\Http\AccueilController;
use Blobora\Modules\Vestiaire_enfants\Http\ApiController;
use Blobora\Modules\Vestiaire_enfants\Http\DemandesController;
use Blobora\Modules\Vestiaire_enfants\Http\Middleware\PorteeEnfantsMiddleware;
use Blobora\Modules\Vestiaire_enfants\Http\PartageController;
use Blobora\Modules\Vestiaire_enfants\Http\PretsController;
use Blobora\Modules\Vestiaire_enfants\Http\PublicController;
use Blobora\Modules\Vestiaire_enfants\Http\ReglagesController;
use Blobora\Modules\Vestiaire_enfants\Http\RegroupementsController;
use Blobora\Modules\Vestiaire_enfants\Http\VetementsController;
use Blobora\Modules\Vestiaire_enfants\Service\CataloguePublic;
use Blobora\Modules\Vestiaire_enfants\Service\CorbeilleVetements;
use Blobora\Modules\Vestiaire_enfants\Service\LiensEnfantsVestiaire;
use Blobora\Modules\Vestiaire_enfants\Taches\RappelsPrets;
use Blobora\Modules\Vestiaire_enfants\Taches\RepriseEnfantsTache;

/**
 * Module Vestiaire des enfants — « Blobora: Vestiaire des enfants » (modules/vestiaire_enfants/SPECIFICATION.md) :
 * reprise de l'application Garde-Robe. Vêtements des enfants entre plusieurs
 * foyers, prêts, demandes, ensembles et lots, liens courts et QR codes.
 */
final class Module extends ModuleAbstrait
{
    public const ID = 'vestiaire_enfants';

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
        return ['libelle' => 'vestiaire_enfants.espace.libelle', 'libelle_court' => 'vestiaire_enfants.espace.court', 'ordre' => 25, 'route' => 'vestiaire_enfants.accueil'];
    }

    public function menu(): array
    {
        return [
            ['libelle' => 'vestiaire_enfants.navigation.accueil', 'route' => 'vestiaire_enfants.accueil', 'permission' => Permissions::CONSULTER, 'ordre' => 24],
            ['libelle' => 'vestiaire_enfants.navigation.vetements', 'route' => 'vestiaire_enfants.vetements', 'permission' => Permissions::CONSULTER, 'ordre' => 25],
            ['libelle' => 'vestiaire_enfants.navigation.prets', 'route' => 'vestiaire_enfants.prets', 'permission' => Permissions::CONSULTER, 'ordre' => 26],
            ['libelle' => 'vestiaire_enfants.navigation.demandes', 'route' => 'vestiaire_enfants.demandes', 'permission' => Permissions::DEMANDER, 'ordre' => 27],
            ['libelle' => 'vestiaire_enfants.navigation.ensembles', 'route' => 'vestiaire_enfants.ensembles', 'permission' => Permissions::CONSULTER, 'ordre' => 28],
            ['libelle' => 'vestiaire_enfants.navigation.lots', 'route' => 'vestiaire_enfants.lots', 'permission' => Permissions::CONSULTER, 'ordre' => 29],
            ['libelle' => 'vestiaire_enfants.navigation.reglages_espace', 'route' => 'vestiaire_enfants.reglages', 'permission' => Permissions::GERER, 'ordre' => 31],
            ['libelle' => 'vestiaire_enfants.navigation.reglages', 'route' => 'vestiaire_enfants.reglages', 'permission' => Permissions::GERER, 'ordre' => 25,
                'section' => 'administration', 'resume' => 'vestiaire_enfants.navigation.reglages_resume', 'prefixe' => '/admin/vestiaire-enfants'],
        ];
    }

    public function tuiles(Container $conteneur): array
    {
        return [$conteneur->get(TuileVestiaire::class)];
    }

    public function aFaire(Container $conteneur): array
    {
        return [$conteneur->get(AFaireVestiaire::class)];
    }

    public function actionsRapides(): array
    {
        return [
            ['libelle' => 'vestiaire_enfants.actions_rapides.vetement', 'route' => 'vestiaire_enfants.vetements.nouveau', 'permission' => Permissions::CREER, 'ordre' => 15],
            ['libelle' => 'vestiaire_enfants.actions_rapides.pret', 'route' => 'vestiaire_enfants.prets.nouveau', 'permission' => Permissions::PRETER, 'ordre' => 16],
        ];
    }

    public function recherches(Container $conteneur): array
    {
        return [$conteneur->get(RechercheVestiaire::class)];
    }

    public function taches(Container $conteneur): array
    {
        return [$conteneur->get(RappelsPrets::class), $conteneur->get(RepriseEnfantsTache::class)];
    }

    public function commandes(Container $conteneur): array
    {
        return [$conteneur->get(ReprendreEnfants::class)];
    }

    public function liensEnfants(Container $conteneur): array
    {
        return [$conteneur->get(LiensEnfantsVestiaire::class)];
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
        // Portée des enfants (VDE-03) : chaque lecture de vêtement suit les enfants que le compte voit.
        $portee = ['middlewares' => [PorteeEnfantsMiddleware::class]];
        $voir = ['permission' => Permissions::CONSULTER] + $portee;
        $creer = ['permission' => Permissions::CREER] + $portee;
        $modifier = ['permission' => Permissions::MODIFIER] + $portee;
        $preter = ['permission' => Permissions::PRETER] + $portee;
        $demander = ['permission' => Permissions::DEMANDER] + $portee;
        $gerer = ['permission' => Permissions::GERER] + $portee;

        $routes->get('/vestiaire-enfants', [AccueilController::class, 'page'], ['nom' => 'vestiaire_enfants.accueil'] + $voir);

        // Vêtements.
        $vetement = '/vestiaire-enfants/vetements/'.$code;
        $routes->get('/vestiaire-enfants/vetements', [VetementsController::class, 'liste'], ['nom' => 'vestiaire_enfants.vetements'] + $voir);
        $routes->get('/vestiaire-enfants/vetements/nouveau', [VetementsController::class, 'nouveau'], ['nom' => 'vestiaire_enfants.vetements.nouveau'] + $creer);
        $routes->post('/vestiaire-enfants/vetements', [VetementsController::class, 'creer'], ['nom' => 'vestiaire_enfants.vetements.creer'] + $creer);
        $routes->get($vetement, [VetementsController::class, 'fiche'], ['nom' => 'vestiaire_enfants.vetements.fiche'] + $voir);
        $routes->get($vetement.'/historique', [VetementsController::class, 'historique'], ['nom' => 'vestiaire_enfants.vetements.historique'] + $voir);
        $routes->get($vetement.'/modifier', [VetementsController::class, 'edition'], ['nom' => 'vestiaire_enfants.vetements.edition'] + $modifier);
        $routes->post($vetement, [VetementsController::class, 'enregistrer'], ['nom' => 'vestiaire_enfants.vetements.enregistrer'] + $modifier);
        $routes->post($vetement.'/photo/retirer', [VetementsController::class, 'retirerPhoto'], ['nom' => 'vestiaire_enfants.vetements.photo_retirer'] + $modifier);
        $routes->post($vetement.'/perdu', [VetementsController::class, 'perdu'], ['nom' => 'vestiaire_enfants.vetements.perdu', 'permission' => Permissions::PERTE] + $portee);
        $routes->post($vetement.'/retrouve', [VetementsController::class, 'retrouve'], ['nom' => 'vestiaire_enfants.vetements.retrouve', 'permission' => Permissions::PERTE] + $portee);
        $routes->post($vetement.'/archiver', [VetementsController::class, 'archiver'], ['nom' => 'vestiaire_enfants.vetements.archiver', 'permission' => Permissions::ARCHIVER] + $portee);
        $routes->post($vetement.'/desarchiver', [VetementsController::class, 'desarchiver'], ['nom' => 'vestiaire_enfants.vetements.desarchiver', 'permission' => Permissions::ARCHIVER] + $portee);
        $routes->post($vetement.'/corbeille', [VetementsController::class, 'corbeille'], ['nom' => 'vestiaire_enfants.vetements.corbeille', 'permission' => Permissions::CORBEILLE] + $portee);
        $routes->get($vetement.'/etiquette', [PartageController::class, 'etiquetteVetement'], ['nom' => 'vestiaire_enfants.vetements.etiquette'] + $voir);

        // Prêts.
        $lot = '/vestiaire-enfants/prets/'.$code;
        $routes->get('/vestiaire-enfants/prets', [PretsController::class, 'liste'], ['nom' => 'vestiaire_enfants.prets'] + $voir);
        $routes->get('/vestiaire-enfants/prets/nouveau', [PretsController::class, 'nouveau'], ['nom' => 'vestiaire_enfants.prets.nouveau'] + $preter);
        $routes->post('/vestiaire-enfants/prets', [PretsController::class, 'creer'], ['nom' => 'vestiaire_enfants.prets.creer'] + $preter);
        $routes->get($lot, [PretsController::class, 'lot'], ['nom' => 'vestiaire_enfants.prets.lot'] + $voir);
        foreach (['rendre', 'signaler', 'refuser'] as $action) {
            $routes->post($lot.'/'.$action, [PretsController::class, $action], ['nom' => 'vestiaire_enfants.prets.'.$action] + $preter);
        }

        // Demandes entre foyers.
        $demande = '/vestiaire-enfants/demandes/'.$code;
        $routes->get('/vestiaire-enfants/demandes', [DemandesController::class, 'liste'], ['nom' => 'vestiaire_enfants.demandes'] + $demander);
        $routes->get('/vestiaire-enfants/demandes/nouvelle', [DemandesController::class, 'nouvelle'], ['nom' => 'vestiaire_enfants.demandes.nouvelle'] + $demander);
        $routes->post('/vestiaire-enfants/demandes', [DemandesController::class, 'creer'], ['nom' => 'vestiaire_enfants.demandes.creer'] + $demander);
        $routes->get($demande, [DemandesController::class, 'fiche'], ['nom' => 'vestiaire_enfants.demandes.fiche'] + $demander);
        foreach (['accepter', 'refuser', 'apporter', 'annuler'] as $action) {
            $routes->post($demande.'/'.$action, [DemandesController::class, $action], ['nom' => 'vestiaire_enfants.demandes.'.$action] + $demander);
        }

        // Ensembles et lots.
        $routes->get('/vestiaire-enfants/regrouper', [RegroupementsController::class, 'composer'], ['nom' => 'vestiaire_enfants.regrouper'] + $modifier);
        $routes->post('/vestiaire-enfants/regrouper', [RegroupementsController::class, 'rattacher'], ['nom' => 'vestiaire_enfants.regrouper.rattacher'] + $modifier);
        foreach (['ensembles', 'lots'] as $pluriel) {
            $base = '/vestiaire-enfants/'.$pluriel;
            $fiche = $base.'/'.$code;
            $routes->get($base, [RegroupementsController::class, 'liste'], ['nom' => 'vestiaire_enfants.'.$pluriel] + $voir);
            $routes->get($base.'/nouveau', [RegroupementsController::class, 'nouveau'], ['nom' => 'vestiaire_enfants.'.$pluriel.'.nouveau'] + $modifier);
            $routes->post($base, [RegroupementsController::class, 'creer'], ['nom' => 'vestiaire_enfants.'.$pluriel.'.creer'] + $modifier);
            $routes->get($fiche, [RegroupementsController::class, 'fiche'], ['nom' => 'vestiaire_enfants.'.$pluriel.'.fiche'] + $voir);
            $routes->get($fiche.'/modifier', [RegroupementsController::class, 'edition'], ['nom' => 'vestiaire_enfants.'.$pluriel.'.edition'] + $modifier);
            $routes->post($fiche, [RegroupementsController::class, 'enregistrer'], ['nom' => 'vestiaire_enfants.'.$pluriel.'.enregistrer'] + $modifier);
            $routes->post($fiche.'/retirer', [RegroupementsController::class, 'retirer'], ['nom' => 'vestiaire_enfants.'.$pluriel.'.retirer'] + $modifier);
            $routes->post($fiche.'/archiver', [RegroupementsController::class, 'archiver'], ['nom' => 'vestiaire_enfants.'.$pluriel.'.archiver', 'permission' => Permissions::ARCHIVER] + $portee);
            $routes->post($fiche.'/desarchiver', [RegroupementsController::class, 'desarchiver'], ['nom' => 'vestiaire_enfants.'.$pluriel.'.desarchiver', 'permission' => Permissions::ARCHIVER] + $portee);
            $routes->get($fiche.'/etiquette', [PartageController::class, 'etiquetteRegroupement'], ['nom' => 'vestiaire_enfants.'.$pluriel.'.etiquette'] + $voir);
        }
        $routes->post('/vestiaire-enfants/lots/'.$code.'/deplacer', [RegroupementsController::class, 'deplacer'], ['nom' => 'vestiaire_enfants.lots.deplacer'] + $modifier);

        // Liens courts (QR codes) : la page décide selon la connexion et la consultation publique.
        $court = ['public' => true] + $portee;
        $routes->get('/ve/v/'.$code, [PartageController::class, 'courtVetement'], ['nom' => 'vestiaire_enfants.court.vetement'] + $court);
        $routes->get('/ve/e/'.$code, [PartageController::class, 'courtEnsemble'], ['nom' => 'vestiaire_enfants.court.ensemble'] + $court);
        $routes->get('/ve/l/'.$code, [PartageController::class, 'courtLot'], ['nom' => 'vestiaire_enfants.court.lot'] + $court);

        // Consultation publique (ADR 0020) : ouverte ou fermée par le réglage de l'administrateur.
        $public = ['public' => true, 'middlewares' => [ConsultationPubliqueMiddleware::class]];
        $routes->get('/public/vestiaire-enfants', [PublicController::class, 'liste'], ['nom' => 'vestiaire_enfants.public'] + $public);
        $routes->get('/public/vestiaire-enfants/vetements/'.$code, [PublicController::class, 'fiche'], ['nom' => 'vestiaire_enfants.public.fiche'] + $public);
        $routes->get('/public/vestiaire-enfants/{type:ensembles|lots}', [PublicController::class, 'regroupements'], ['nom' => 'vestiaire_enfants.public.regroupements'] + $public);
        $routes->get('/public/vestiaire-enfants/{type:ensembles|lots}/'.$code, [PublicController::class, 'regroupement'], ['nom' => 'vestiaire_enfants.public.regroupement'] + $public);
        $routes->get('/public/vestiaire-enfants/vetements/'.$code.'/photo', [PublicController::class, 'photoVetement'], ['nom' => 'vestiaire_enfants.public.photo'] + $public);
        $routes->get('/public/vestiaire-enfants/vetements/'.$code.'/miniature', [PublicController::class, 'miniatureVetement'], ['nom' => 'vestiaire_enfants.public.miniature'] + $public);
        $routes->get('/public/vestiaire-enfants/{type:ensembles|lots}/'.$code.'/photo', [PublicController::class, 'photoRegroupement'], ['nom' => 'vestiaire_enfants.public.regroupement.photo'] + $public);
        $routes->get('/public/vestiaire-enfants/{type:ensembles|lots}/'.$code.'/miniature', [PublicController::class, 'miniatureRegroupement'], ['nom' => 'vestiaire_enfants.public.regroupement.miniature'] + $public);

        // API en lecture, pour les comptes connectés.
        $routes->get('/api/v1/vestiaire-enfants/vetements', [ApiController::class, 'vetements'], ['nom' => 'vestiaire_enfants.api.vetements'] + $voir);
        $routes->get('/api/v1/vestiaire-enfants/vetements/'.$code, [ApiController::class, 'vetement'], ['nom' => 'vestiaire_enfants.api.vetement'] + $voir);
        $routes->get('/api/v1/vestiaire-enfants/{type:ensembles|lots}', [ApiController::class, 'regroupements'], ['nom' => 'vestiaire_enfants.api.regroupements'] + $voir);
        $routes->get('/api/v1/vestiaire-enfants/{type:ensembles|lots}/'.$code, [ApiController::class, 'regroupement'], ['nom' => 'vestiaire_enfants.api.regroupement'] + $voir);

        // Les enfants se gèrent désormais dans Famille (VDE-03) : les anciennes adresses y mènent.
        $routes->get('/vestiaire-enfants/enfants', [ReglagesController::class, 'versFamille'], ['nom' => 'vestiaire_enfants.enfants'] + $voir);
        $routes->get('/vestiaire-enfants/enfants/{suite:.+}', [ReglagesController::class, 'versFamille'], ['nom' => 'vestiaire_enfants.enfants.ancien'] + $voir);

        // Réglages : foyers, listes et reprise des enfants dans Famille.
        $routes->get('/admin/vestiaire-enfants', [ReglagesController::class, 'page'], ['nom' => 'vestiaire_enfants.reglages'] + $gerer);
        $routes->post('/admin/vestiaire-enfants/foyers', [ReglagesController::class, 'inscrireFoyer'], ['nom' => 'vestiaire_enfants.reglages.foyers.inscrire'] + $gerer);
        $routes->post('/admin/vestiaire-enfants/foyers/{id:\d+}', [ReglagesController::class, 'modifierFoyer'], ['nom' => 'vestiaire_enfants.reglages.foyers.modifier'] + $gerer);
        $routes->get('/admin/vestiaire-enfants/listes/{liste:categorie|taille|age|marque|couleur|etat}', [ReglagesController::class, 'liste'], ['nom' => 'vestiaire_enfants.reglages.liste'] + $gerer);
        $routes->post('/admin/vestiaire-enfants/listes/{liste:categorie|taille|age|marque|couleur|etat}', [ReglagesController::class, 'ajouterValeurs'], ['nom' => 'vestiaire_enfants.reglages.liste.ajouter'] + $gerer);
        $routes->post('/admin/vestiaire-enfants/valeurs/{id:\d+}', [ReglagesController::class, 'modifierValeur'], ['nom' => 'vestiaire_enfants.reglages.valeur.modifier'] + $gerer);
        $routes->post('/admin/vestiaire-enfants/reprise', [ReglagesController::class, 'relancerReprise'], ['nom' => 'vestiaire_enfants.reglages.reprise'] + $gerer);
        foreach (['monter', 'descendre', 'supprimer'] as $action) {
            $routes->post('/admin/vestiaire-enfants/valeurs/{id:\d+}/'.$action, [ReglagesController::class, $action.'Valeur'], ['nom' => 'vestiaire_enfants.reglages.valeur.'.$action] + $gerer);
        }
    }
}
