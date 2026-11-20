<?php

declare(strict_types=1);

/*
 * Crée un objet dans un portail de test, depuis un processus séparé (test de
 * concurrence de l'attribution des codes, ACCEPTANCE_TESTS 6.1).
 * Usage : php creer_objet.php <racine> <id auteur> <json de la saisie> <heure de départ (microtime)>
 */

use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Config;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Modules\Stock\Infrastructure\FamilleDepot;
use PortailAsso\Modules\Stock\Module as ModuleStock;
use PortailAsso\Modules\Stock\Service\GestionObjets;

require dirname(__DIR__, 2).'/vendor/autoload.php';

[, $racine, $auteurId, $saisie, $depart] = $argv;
$kernel = new Kernel($racine, Config::charger($racine.'/var', ['PORTAIL_APP_ENV' => 'test']), new ModuleRegistry([new ModuleStock()]));
$kernel->demarrer();
$c = $kernel->conteneur();
$auteur = $c->get(UtilisateurDepot::class)->parId((int) $auteurId) ?? exit(2);
$famille = $c->get(FamilleDepot::class)->parCode('velo') ?? exit(3);
// Tous les processus démarrent au même instant pour se disputer le compteur.
while (microtime(true) < (float) $depart) {
    usleep(1000);
}
[$objet, $erreurs] = $c->get(GestionObjets::class)->creer($famille, json_decode($saisie, true, 8, JSON_THROW_ON_ERROR), $auteur);
echo null === $objet ? 'ERREUR '.json_encode($erreurs) : $objet->code;
