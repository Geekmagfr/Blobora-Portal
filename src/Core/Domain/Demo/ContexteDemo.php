<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Demo;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Domain\Securite\Utilisateur;

/** Ce que le noyau fournit aux jeux de démo des modules : comptes, tiers et date du jour. */
final class ContexteDemo
{
    /**
     * @param array<string, Utilisateur> $comptes par rôle (valeur de Role)
     * @param array<string, int> $tiers tiers de démo par clé (« marc », « mairie »…)
     */
    public function __construct(
        private readonly array $comptes,
        private readonly array $tiers,
        public readonly \DateTimeImmutable $aujourdhui,
    ) {
    }

    public function compte(Role $role): Utilisateur
    {
        return $this->comptes[$role->value] ?? throw new \LogicException('Compte de démo absent : '.$role->value);
    }

    public function tiers(string $cle): int
    {
        return $this->tiers[$cle] ?? throw new \LogicException('Tiers de démo absent : '.$cle);
    }

    /** Date relative au jour du chargement (« -12 days »), au format AAAA-MM-JJ. */
    public function jour(string $decalage = 'today'): string
    {
        return $this->aujourdhui->modify($decalage)->format('Y-m-d');
    }
}
