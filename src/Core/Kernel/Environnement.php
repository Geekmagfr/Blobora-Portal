<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel;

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
