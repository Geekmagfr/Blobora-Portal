<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

final class MigrationException extends \RuntimeException
{
    public function __construct(
        public readonly Migration $migration,
        public readonly int $instructionsReussies,
        public readonly int $instructionsTotal,
        string $message,
        ?\Throwable $precedente = null,
    ) {
        parent::__construct($message, 0, $precedente);
    }

    public function estPartielle(): bool
    {
        return $this->instructionsReussies > 0;
    }

    public function conseilReprise(): string
    {
        if (!$this->estPartielle()) {
            return sprintf('La migration %s n\'a rien modifié : corrigez la cause puis relancez.', $this->migration->libelle());
        }

        return sprintf(
            'La migration %s est partiellement appliquée (%d instruction(s) sur %d). Le DDL MySQL n\'étant pas transactionnel, '
            .'restaurez la sauvegarde ou annulez manuellement les instructions déjà exécutées, puis relancez.',
            $this->migration->libelle(),
            $this->instructionsReussies,
            $this->instructionsTotal,
        );
    }
}
