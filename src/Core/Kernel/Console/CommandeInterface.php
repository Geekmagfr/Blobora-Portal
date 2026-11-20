<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Console;

/** Commande `bin/console` déclarée par un module (nom préfixé : « stock:… »). */
interface CommandeInterface
{
    public function nom(): string;

    /** Ligne d'aide (usage et rôle). */
    public function description(): string;

    /**
     * @param list<string> $arguments arguments après le nom de la commande
     * @param \Closure(string): void $ecrire écrit une ligne sur la sortie
     *
     * @return int code de sortie (0 = succès)
     */
    public function executer(array $arguments, \Closure $ecrire): int;
}
