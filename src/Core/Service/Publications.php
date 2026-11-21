<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Public\PublicationInterface;

/** Publications déclarées par les modules actifs (Module::publications()). */
final class Publications
{
    /** @param list<PublicationInterface> $publications */
    public function __construct(private readonly array $publications)
    {
    }

    /** @return list<PublicationInterface> */
    public function toutes(): array
    {
        return $this->publications;
    }
}
