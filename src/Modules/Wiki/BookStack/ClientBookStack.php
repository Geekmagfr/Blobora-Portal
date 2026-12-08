<?php

declare(strict_types=1);

namespace Blobora\Modules\Wiki\BookStack;

use Blobora\Core\Infrastructure\Http\ClientHttpInterface;

/**
 * API REST de BookStack (jeton : identifiant + secret, en-tête
 * « Authorization: Token <id>:<secret> »). Appels réels dans tous les
 * environnements (décision du 05/12/2026, spécification §3.1).
 */
final class ClientBookStack
{
    public function __construct(private readonly ClientHttpInterface $http)
    {
    }

    /** Essai en lecture : une seule étagère de livres demandée. */
    public function essayer(string $adresse, string $jetonId, string $jetonSecret): ResultatEssai
    {
        $reponse = $this->http->requete('GET', rtrim($adresse, '/').'/api/books', ['count' => '1'], [
            'Authorization' => 'Token '.$jetonId.':'.$jetonSecret,
            'Accept' => 'application/json',
        ], 8);

        return ResultatEssai::depuisStatut($reponse['statut'], $reponse['corps']);
    }
}
