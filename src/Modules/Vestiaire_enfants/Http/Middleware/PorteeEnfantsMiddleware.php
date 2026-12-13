<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Http\Middleware;

use Blobora\Core\Http\ContexteSession;
use Blobora\Core\Kernel\Http\MiddlewareInterface;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Modules\Vestiaire_enfants\Service\PorteeEnfants;

/**
 * Fixe la portée des enfants (PorteeEnfants) sur le compte connecté, pour toutes les
 * routes du Vestiaire réservées aux comptes (écrans, API, liens courts) : chaque lecture
 * de vêtement ne rend alors que ceux des enfants que ce compte voit (VDE-03).
 */
final class PorteeEnfantsMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly PorteeEnfants $portee)
    {
    }

    public function traiter(Request $requete, callable $suivant): Response
    {
        $contexte = $requete->attribut(ContexteSession::ATTRIBUT);
        $this->portee->fixer($contexte instanceof ContexteSession ? $contexte->utilisateur() : null);

        return $suivant($requete);
    }
}
