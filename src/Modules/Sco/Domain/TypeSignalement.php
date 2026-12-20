<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/** Événement qui change une journée de classe (SPECIFICATION §4.3). */
enum TypeSignalement: string
{
    case Absent = 'absent';
    case Annule = 'annule';
    case Deplace = 'deplace';
    case PasDeCours = 'pas_de_cours';

    /** Les cours concernés n'ont pas lieu. */
    public function supprime(): bool
    {
        return self::Deplace !== $this;
    }

    /** Toute la journée, quelle que soit la plage saisie. */
    public function journeeEntiere(): bool
    {
        return self::PasDeCours === $this;
    }
}
