<?php

declare(strict_types=1);

/*
 * portail-asso — point d'entrée HTTP unique.
 * Tout le reste du code vit hors de la racine web (src/, templates/, var/…).
 */

use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Kernel;

require dirname(__DIR__).'/vendor/autoload.php';

$kernel = Kernel::depuisRacine(dirname(__DIR__));
$kernel->handle(Request::depuisGlobales())->envoyer();
// La réponse est partie (FPM) : diffusion des événements sans faire attendre la personne.
if (\function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}
$kernel->terminer();
