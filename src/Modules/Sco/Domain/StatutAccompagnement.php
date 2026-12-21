<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/** Réponse d'un parent à une sortie (SPECIFICATION §9). */
enum StatutAccompagnement: string
{
    case Disponible = 'disponible';
    case Confirme = 'confirme';
    case Indisponible = 'indisponible';

    /** Le parent accompagne ou peut accompagner. */
    public function accompagne(): bool
    {
        return self::Indisponible !== $this;
    }
}
