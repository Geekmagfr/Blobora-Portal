<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Securite;

final class Session
{
    /** @param array<string, mixed> $donnees */
    public function __construct(
        public readonly int $id,
        public readonly int $utilisateurId,
        public readonly string $jetonCsrf,
        public readonly array $donnees,
        public readonly \DateTimeImmutable $derniereActivite,
    ) {
    }
}
