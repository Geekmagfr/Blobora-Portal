<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Securite;

/**
 * Durée d'inactivité avant déconnexion automatique (paramètre « session.duree »).
 * Défaut : illimitée (décision du 19/11/2026) ; l'administrateur peut la réduire.
 */
enum DureeSession: string
{
    case Illimitee = 'illimitee';
    case DouzeHeures = '12h';
    case SeptJours = '7j';
    case TrenteJours = '30j';

    /** Secondes d'inactivité tolérées ; null = jamais d'expiration. */
    public function secondes(): ?int
    {
        return match ($this) {
            self::Illimitee => null,
            self::DouzeHeures => 12 * 3600,
            self::SeptJours => 7 * 86400,
            self::TrenteJours => 30 * 86400,
        };
    }

    /** Durée de vie du cookie : la durée choisie, ou le maximum accepté par les navigateurs (400 jours). */
    public function vieCookie(): int
    {
        return $this->secondes() ?? 400 * 86400;
    }
}
