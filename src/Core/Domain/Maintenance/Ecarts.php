<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Maintenance;

/** Résultat d'un contrôle : nombre d'écarts et quelques exemples lisibles (sans donnée personnelle). */
final class Ecarts
{
    public const EXEMPLES_MAX = 20;

    /** @param list<string> $exemples */
    public function __construct(public readonly int $nombre, public readonly array $exemples = [])
    {
    }

    /** @param list<string> $exemples */
    public static function depuis(array $exemples): self
    {
        return new self(\count($exemples), \array_slice($exemples, 0, self::EXEMPLES_MAX));
    }

    public function estVide(): bool
    {
        return 0 === $this->nombre;
    }
}
