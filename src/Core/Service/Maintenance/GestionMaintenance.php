<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Maintenance;

use PortailAsso\Core\Domain\Maintenance\ControleInterface;
use PortailAsso\Core\Domain\Maintenance\Ecarts;

/**
 * Écran Maintenance (SPECIFICATION.md §22.4, ADR 0022) : contrôles de cohérence
 * du noyau et des modules, réparation, et passage quotidien (orphelins détectés,
 * caches recalculables corrigés).
 */
final class GestionMaintenance
{
    public const TYPE = 'maintenance';

    /** @param list<ControleInterface> $controles */
    public function __construct(private readonly array $controles, private readonly GestionOrphelins $orphelins)
    {
    }

    /** @return list<array{controle: ControleInterface, ecarts: Ecarts}> */
    public function etat(): array
    {
        return array_map(static fn (ControleInterface $c): array => ['controle' => $c, 'ecarts' => $c->verifier()], $this->controles);
    }

    public function controle(string $code): ?ControleInterface
    {
        foreach ($this->controles as $c) {
            if ($c->code() === $code) {
                return $c;
            }
        }

        return null;
    }

    /** Tâche quotidienne : un court rapport, sans donnée personnelle. */
    public function quotidien(\DateTimeImmutable $maintenant): string
    {
        $morceaux = [];
        foreach ($this->controles as $c) {
            if ($c->automatique() && !$c->verifier()->estVide()) {
                $morceaux[] = sprintf('%s : %d correction(s)', $c->code(), $c->reparer(null));
            }
        }
        $morceaux[] = sprintf('%d fichier(s) orphelin(s) en attente', $this->orphelins->detecter($maintenant));

        return implode(' ; ', $morceaux).'.';
    }
}
