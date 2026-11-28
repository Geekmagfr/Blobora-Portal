<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse;

use PortailAsso\Core\Domain\Paiement\EncaissementsInterface;
use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Module\ModuleAbstrait;
use PortailAsso\Modules\Caisse\Accueil\AFaireCaisse;
use PortailAsso\Modules\Caisse\Accueil\AFaireEnvois;
use PortailAsso\Modules\Caisse\Accueil\TuileCaisse;
use PortailAsso\Modules\Caisse\Http\CaisseController;
use PortailAsso\Modules\Caisse\Http\ReglagesCaisseController;
use PortailAsso\Modules\Caisse\Http\RemisesController;
use PortailAsso\Modules\Caisse\Infrastructure\LiensTiersCaisse;
use PortailAsso\Modules\Caisse\Paheko\DestinationPaheko;
use PortailAsso\Modules\Caisse\Service\EncaissementsCaisse;
use PortailAsso\Modules\Caisse\Taches\RattrapageEnvois;

/**
 * Module Caisse (modules/adherents/SPECIFICATION.md §3, ADR 0029 et 0030) :
 * encaissements saisis sur le terrain, caisses, remises en banque, export
 * comptable. La comptabilité elle-même est tenue dans Paheko (phase 35).
 */
final class Module extends ModuleAbstrait
{
    public const ID = 'caisse';

    /** Écriture à transmettre à la comptabilité (boîte d'envoi, destination Paheko seulement). */
    public const EVENEMENT_ECRITURE = 'caisse.ecriture';

    public function id(): string
    {
        return self::ID;
    }

    public function libelle(): string
    {
        return 'caisse.module.nom';
    }

    public function version(): string
    {
        return '1.2.1';
    }

    /** Tâches au format de la 1.10 du noyau (icône, compte rendu rédigé). */
    public function dependances(): array
    {
        return ['core' => '>=1.10'];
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
        // Les autres modules (vente du Stock) encaissent par le contrat du noyau.
        $conteneur->definir(EncaissementsInterface::class, static fn (Container $c): EncaissementsInterface => $c->get(EncaissementsCaisse::class));
    }

    public function espace(): array
    {
        return ['libelle' => 'caisse.espace.libelle', 'libelle_court' => 'caisse.espace.court', 'icone' => '💶', 'ordre' => 40, 'barre' => 90, 'route' => 'caisse.accueil'];
    }

    public function menu(): array
    {
        return [
            ['libelle' => 'caisse.navigation.encaissements', 'route' => 'caisse.accueil', 'permission' => Permissions::ENCAISSER, 'ordre' => 40],
            ['libelle' => 'caisse.navigation.encaisser', 'route' => 'caisse.encaisser', 'permission' => Permissions::ENCAISSER, 'ordre' => 41],
            ['libelle' => 'caisse.navigation.remises', 'route' => 'caisse.remises', 'permission' => Permissions::REMETTRE, 'ordre' => 42],
            ['libelle' => 'caisse.navigation.reglages', 'route' => 'caisse.reglages', 'permission' => Permissions::CONFIGURER, 'ordre' => 40,
                'section' => 'administration', 'icone' => '💶', 'resume' => 'caisse.navigation.reglages_resume', 'prefixe' => '/admin/caisse'],
        ];
    }

    public function tuiles(Container $conteneur): array
    {
        return [$conteneur->get(TuileCaisse::class)];
    }

    public function aFaire(Container $conteneur): array
    {
        return [$conteneur->get(AFaireCaisse::class), $conteneur->get(AFaireEnvois::class)];
    }

    public function actionsRapides(): array
    {
        return [['libelle' => 'caisse.actions_rapides.encaisser', 'route' => 'caisse.encaisser', 'icone' => '💶', 'permission' => Permissions::ENCAISSER, 'ordre' => 40]];
    }

    public function evenements(): array
    {
        return [self::EVENEMENT_ECRITURE => ['libelle' => 'caisse.evenements.ecriture.libelle', 'message' => 'caisse.evenements.ecriture.message', 'interne' => true]];
    }

    public function destinations(Container $conteneur): array
    {
        return [$conteneur->get(DestinationPaheko::class)];
    }

    public function taches(Container $conteneur): array
    {
        return [$conteneur->get(RattrapageEnvois::class)];
    }

    public function liensTiers(Container $conteneur): array
    {
        return [$conteneur->get(LiensTiersCaisse::class)];
    }

    public function routes(RouteCollection $routes): void
    {
        $encaisser = ['permission' => Permissions::ENCAISSER];
        $voirTout = ['permission' => Permissions::VOIR_TOUT];
        $remettre = ['permission' => Permissions::REMETTRE];
        $configurer = ['permission' => Permissions::CONFIGURER];
        $enc = '{numero:ENC-\d{4}-\d{4,9}}';
        $rem = '{numero:REM-\d{4}-\d{4,9}}';
        $routes->get('/caisse', [CaisseController::class, 'accueil'], ['nom' => 'caisse.accueil'] + $encaisser);
        $routes->get('/caisse/encaisser', [CaisseController::class, 'formulaire'], ['nom' => 'caisse.encaisser'] + $encaisser);
        $routes->post('/caisse/encaissements', [CaisseController::class, 'encaisser'], ['nom' => 'caisse.encaissements.creer'] + $encaisser);
        $routes->get('/caisse/encaissements/'.$enc, [CaisseController::class, 'fiche'], ['nom' => 'caisse.encaissements.fiche'] + $encaisser);
        $routes->post('/caisse/encaissements/'.$enc.'/annuler', [CaisseController::class, 'annuler'], ['nom' => 'caisse.encaissements.annuler'] + $encaisser);
        $routes->get('/caisse/export', [CaisseController::class, 'export'], ['nom' => 'caisse.export'] + $voirTout);
        $routes->get('/caisse/export/comptable', [CaisseController::class, 'exportComptable'], ['nom' => 'caisse.export.comptable'] + $voirTout);
        $routes->get('/caisse/remises', [RemisesController::class, 'liste'], ['nom' => 'caisse.remises'] + $remettre);
        $routes->get('/caisse/remises/nouvelle', [RemisesController::class, 'formulaire'], ['nom' => 'caisse.remises.nouvelle'] + $remettre);
        $routes->post('/caisse/remises', [RemisesController::class, 'remettre'], ['nom' => 'caisse.remises.creer'] + $remettre);
        $routes->get('/caisse/remises/'.$rem, [RemisesController::class, 'fiche'], ['nom' => 'caisse.remises.fiche'] + $remettre);
        $routes->post('/caisse/remises/'.$rem.'/annuler', [RemisesController::class, 'annuler'], ['nom' => 'caisse.remises.annuler'] + $remettre);
        $routes->get('/admin/caisse', [ReglagesCaisseController::class, 'page'], ['nom' => 'caisse.reglages'] + $configurer);
        $routes->post('/admin/caisse/comptes', [ReglagesCaisseController::class, 'comptes'], ['nom' => 'caisse.reglages.comptes'] + $configurer);
        $routes->post('/admin/caisse/caisses', [ReglagesCaisseController::class, 'ajouterCaisse'], ['nom' => 'caisse.reglages.caisses.ajouter'] + $configurer);
        $routes->post('/admin/caisse/caisses/{id:\d+}', [ReglagesCaisseController::class, 'modifierCaisse'], ['nom' => 'caisse.reglages.caisses.modifier'] + $configurer);
        $routes->post('/admin/caisse/caisses/{id:\d+}/defaut', [ReglagesCaisseController::class, 'parDefaut'], ['nom' => 'caisse.reglages.caisses.defaut'] + $configurer);
        $routes->post('/admin/caisse/paheko', [ReglagesCaisseController::class, 'paheko'], ['nom' => 'caisse.reglages.paheko'] + $configurer);
        $routes->post('/admin/caisse/paheko/verifier', [ReglagesCaisseController::class, 'verifierPaheko'], ['nom' => 'caisse.reglages.paheko.verifier'] + $configurer);
        $routes->post('/admin/caisse/paheko/comptes', [ReglagesCaisseController::class, 'validerComptes'], ['nom' => 'caisse.reglages.paheko.comptes'] + $configurer);
        $routes->post('/admin/caisse/paheko/envois/{ecriture:(?:ENC|REM)-\d{4}-\d{4,9}(?:-ESP|-CHQ)?(?:-ANNUL)?}/renvoyer', [ReglagesCaisseController::class, 'renvoyer'],
            ['nom' => 'caisse.reglages.paheko.renvoyer'] + $configurer);
        $routes->post('/admin/caisse/natures/{id:\d+}', [ReglagesCaisseController::class, 'modifierNature'], ['nom' => 'caisse.reglages.natures.modifier'] + $configurer);
    }
}
