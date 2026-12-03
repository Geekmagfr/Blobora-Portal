<?php

declare(strict_types=1);

/*
 * Blobora — point d'entrée HTTP unique.
 * Tout le reste du code vit hors de la racine web (src/, templates/, var/…).
 */

use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Kernel;

$racine = dirname(__DIR__);

/*
 * Garde de secours d'une mise à jour (docs/specifications/mises-a-jour.md §8, ADR 0040).
 * CONTRAT STABLE, à garder dans toutes les versions, AVANT tout chargement du code : pendant une
 * mise à jour, /mise-a-jour/secours est servi par la copie du secours de la version d'avant, même
 * si le nouveau code ne démarre plus.
 */
if (str_starts_with((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/mise-a-jour/secours')
    && is_file($racine.'/var/mises-a-jour/en-cours.json')) {
    $enCours = json_decode((string) file_get_contents($racine.'/var/mises-a-jour/en-cours.json'), true);
    $operation = is_array($enCours) && is_string($enCours['uuid'] ?? null) ? $enCours['uuid'] : '';
    $secours = $racine.'/var/mises-a-jour/'.$operation.'/secours.php';
    if (1 === preg_match('/^[0-9a-f-]{36}$/', $operation) && is_file($secours)) {
        require $secours;
        Blobora\Core\MiseAJour\Secours::executer($racine);

        return;
    }
}

require $racine.'/vendor/autoload.php';

$kernel = Kernel::depuisRacine($racine);
$kernel->handle(Request::depuisGlobales())->envoyer();
// La réponse est partie (FPM) : diffusion des événements sans faire attendre la personne.
if (\function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}
$kernel->terminer();
