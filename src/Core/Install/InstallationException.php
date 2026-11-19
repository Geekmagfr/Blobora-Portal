<?php

declare(strict_types=1);

namespace PortailAsso\Core\Install;

/**
 * Échec d'une étape : le message est une clé de traduction compréhensible par
 * un bénévole ; le détail technique (exception précédente) va dans le log.
 */
final class InstallationException extends \RuntimeException
{
    public function __construct(public readonly string $cleMessage, ?\Throwable $precedente = null)
    {
        parent::__construct($cleMessage, 0, $precedente);
    }
}
