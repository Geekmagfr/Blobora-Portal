<?php

declare(strict_types=1);

namespace PortailAsso\Core\Install;

final class ResultatEtape
{
    public function __construct(
        public readonly Etape $etape,
        public readonly StatutEtape $statut,
        /** Clé de traduction expliquant un échec ou une étape sans objet. */
        public readonly ?string $message = null,
    ) {
    }
}
