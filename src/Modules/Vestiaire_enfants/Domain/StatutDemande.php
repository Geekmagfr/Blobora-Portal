<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Domain;

/** Suivi d'une demande de vêtements entre foyers. */
enum StatutDemande: string
{
    case Attente = 'attente';
    case Acceptee = 'acceptee';
    case Refusee = 'refusee';
    case Apportee = 'apportee';
    case Annulee = 'annulee';

    public function ouverte(): bool
    {
        return self::Attente === $this || self::Acceptee === $this;
    }

    /** Ordre d'affichage : en attente, acceptée, puis les closes. */
    public function rang(): int
    {
        return match ($this) {
            self::Attente => 0,
            self::Acceptee => 1,
            self::Refusee => 2,
            self::Apportee => 3,
            self::Annulee => 4,
        };
    }
}
