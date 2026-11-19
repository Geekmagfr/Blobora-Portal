<?php

declare(strict_types=1);

namespace PortailAsso\Core\Install;

/** Résultat d'un contrôle de prérequis ; libellé et détail sont des clés de traduction. */
final class Verification
{
    /** @param array<string, scalar> $parametres remplacements pour la traduction */
    public function __construct(
        public readonly string $code,
        public readonly StatutVerification $statut,
        public readonly array $parametres = [],
    ) {
    }

    public function estBloquante(): bool
    {
        return StatutVerification::Bloquant === $this->statut;
    }
}
