<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** État d'un chantier, choisi par un membre (SPECIFICATION §4.2.2). */
enum EtatChantier: string
{
    case Envisage = 'envisage';
    case EnCours = 'en_cours';
    case Termine = 'termine';
    case Abandonne = 'abandonne';

    /** Terminé ou abandonné : ses jalons ne sont plus à faire. */
    public function estClos(): bool
    {
        return self::Termine === $this || self::Abandonne === $this;
    }
}
