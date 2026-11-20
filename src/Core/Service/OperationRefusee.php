<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

/** Règle métier qui interdit l'opération ; le message est une clé de traduction. */
final class OperationRefusee extends \RuntimeException
{
    /** @param array<string, string|int> $parametres remplacements de la traduction */
    public function __construct(public readonly string $cleMessage, public readonly array $parametres = [])
    {
        parent::__construct($cleMessage);
    }
}
