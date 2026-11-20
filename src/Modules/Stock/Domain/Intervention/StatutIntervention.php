<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Intervention;

/** Statut d'une intervention (SPECIFICATION.md §10). À faire et en cours sont « ouvertes ». */
enum StatutIntervention: string
{
    case AFaire = 'a_faire';
    case EnCours = 'en_cours';
    case Terminee = 'terminee';
    case Annulee = 'annulee';

    public function estOuverte(): bool
    {
        return self::AFaire === $this || self::EnCours === $this;
    }
}
