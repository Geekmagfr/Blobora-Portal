<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Tiers;

enum TypeTiers: string
{
    case Personne = 'personne';
    case Organisation = 'organisation';
}
