<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel;

/**
 * Mode d'exécution technique (`app.env` : prod, dev, test) : traces, gabarits, transports de
 * test, HTTP local. Ce n'est pas l'environnement du portail (production, recette…), qui est
 * {@see \Blobora\Core\Domain\Environnement\EnvironnementPortail} (ADR 0043).
 */
enum Environnement: string
{
    case Production = 'prod';
    case Developpement = 'dev';
    case Test = 'test';

    public static function depuis(?string $valeur): self
    {
        return match (strtolower(trim((string) $valeur))) {
            'dev', 'development', 'developpement' => self::Developpement,
            'test', 'testing' => self::Test,
            default => self::Production,
        };
    }

    public function afficheTraces(): bool
    {
        return self::Production !== $this;
    }
}
