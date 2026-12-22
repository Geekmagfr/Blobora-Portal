<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Domain;

final readonly class JourFerie
{
    public function __construct(
        public \DateTimeImmutable $date,
        public string $libelle,
        public bool $local = false,
    ) {
    }

    public function weekend(): bool
    {
        return (int) $this->date->format('N') >= 6;
    }
}
