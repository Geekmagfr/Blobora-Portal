<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Pret;

/** Statut d'un prêt (SPECIFICATION.md §9). Réservé et en cours sont « actifs ». */
enum StatutPret: string
{
    case Reserve = 'reserve';
    case EnCours = 'en_cours';
    case Clos = 'clos';
    case Annule = 'annule';

    public function estActif(): bool
    {
        return self::Reserve === $this || self::EnCours === $this;
    }
}
