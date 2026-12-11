<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Domain;

/**
 * Échec d'une opération Git, porteur d'un code stable du contrat.
 *
 * Le message ne contient jamais de chemin absolu, de commande ni de sortie brute.
 * Les détails éventuels sont assainis et bornés (contrat §5).
 */
final class ErreurGit extends \RuntimeException
{
    /** @param array<string, string|int|bool> $details */
    public function __construct(
        private readonly CodeErreurGit $codeErreur,
        ?string $message = null,
        private readonly array $details = [],
    ) {
        parent::__construct($message ?? $codeErreur->message());
    }

    public function codeErreur(): CodeErreurGit
    {
        return $this->codeErreur;
    }

    /** @return array<string, string|int|bool> */
    public function details(): array
    {
        return $this->details;
    }
}
