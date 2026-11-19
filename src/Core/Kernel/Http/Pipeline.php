<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Http;

/**
 * Chaîne de middlewares : chacun peut court-circuiter, enrichir la requête
 * ou modifier la réponse, dans l'ordre d'enregistrement.
 */
final class Pipeline
{
    /** @var list<MiddlewareInterface> */
    private array $middlewares = [];

    public function ajouter(MiddlewareInterface $middleware): self
    {
        $this->middlewares[] = $middleware;

        return $this;
    }

    /**
     * @param callable(Request): Response $noyau
     */
    public function executer(Request $requete, callable $noyau): Response
    {
        $chaine = $noyau;
        foreach (array_reverse($this->middlewares) as $middleware) {
            $suivant = $chaine;
            $chaine = static fn (Request $r): Response => $middleware->traiter($r, $suivant);
        }

        return $chaine($requete);
    }
}
