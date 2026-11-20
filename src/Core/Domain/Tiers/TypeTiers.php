<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Tiers;

enum TypeTiers: string
{
    case Personne = 'personne';
    case Organisation = 'organisation';
}
