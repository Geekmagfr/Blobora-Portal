<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Fichier;

/** Fichier refusé ; le message est une clé de traduction compréhensible par un bénévole. */
final class FichierRefuse extends \RuntimeException
{
    /** @param array<string, scalar> $parametres */
    public function __construct(public readonly string $cleMessage, public readonly array $parametres = [])
    {
        parent::__construct($cleMessage);
    }
}
