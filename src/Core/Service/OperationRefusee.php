<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

/** Règle métier qui interdit l'opération ; le message est une clé de traduction. */
final class OperationRefusee extends \RuntimeException
{
    public function __construct(public readonly string $cleMessage)
    {
        parent::__construct($cleMessage);
    }
}
