<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Module;

/** Manifeste absent, illisible ou incomplet : le module est indisponible, jamais le portail. */
final class ManifesteInvalide extends \RuntimeException
{
    /** @param list<string> $erreurs */
    public function __construct(public readonly string $source, public readonly array $erreurs)
    {
        parent::__construct(sprintf('Manifeste invalide (%s) : %s', $source, implode(' ; ', $erreurs)));
    }
}
