<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Aide\Console;

use PortailAsso\Core\Kernel\Console\CommandeInterface;
use PortailAsso\Modules\Aide\Service\CatalogueAide;

/** `bin/console aide:compiler` : recompile l'aide sans attendre la première visite (deploy.sh). */
final class CommandeCompiler implements CommandeInterface
{
    public function __construct(private readonly CatalogueAide $catalogue)
    {
    }

    public function nom(): string
    {
        return 'aide:compiler';
    }

    public function description(): string
    {
        return 'aide:compiler  Recompile les articles d\'aide du noyau et des modules dans var/cache/aide/';
    }

    public function executer(array $arguments, \Closure $ecrire): int
    {
        $catalogue = $this->catalogue->compiler();
        foreach ($catalogue->erreurs as $erreur) {
            $ecrire('  ERREUR : '.$erreur);
        }
        $ecrire(sprintf('%d article(s) compilé(s), %d erreur(s).', \count($catalogue->articles), \count($catalogue->erreurs)));

        return [] === $catalogue->erreurs ? 0 : 1;
    }
}
