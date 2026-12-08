<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Service;

/**
 * Échec d'une étape de publication ou de renouvellement : message compréhensible (clé de traduction
 * et paramètres), jamais de secret.
 */
final class EchecPublication extends \RuntimeException
{
    /** @param array<string, string> $parametres */
    public function __construct(public readonly string $cle, public readonly array $parametres = [])
    {
        parent::__construct($cle);
    }
}
