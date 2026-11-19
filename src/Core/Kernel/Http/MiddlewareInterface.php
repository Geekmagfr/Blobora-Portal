<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Http;

interface MiddlewareInterface
{
    /**
     * @param callable(Request): Response $suivant
     */
    public function traiter(Request $requete, callable $suivant): Response;
}
