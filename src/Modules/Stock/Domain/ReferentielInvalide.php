<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/** Saisie refusée ; le message est une clé de traduction. */
final class ReferentielInvalide extends \InvalidArgumentException
{
    public function __construct(public readonly string $cleMessage)
    {
        parent::__construct($cleMessage);
    }
}
