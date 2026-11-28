<?php

declare(strict_types=1);

namespace Blobora\Modules\Stock\Console;

use Blobora\Core\Kernel\Console\CommandeInterface;
use Blobora\Core\Service\GestionChamps;
use Blobora\Modules\Stock\Infrastructure\CiblesChampsStock;

/**
 * `bin/console stock:indexer-champs` : crée les colonnes virtuelles indexées des
 * champs personnalisés filtrables et retire celles des champs qui ne le sont plus
 * (réparation après une restauration partielle, par exemple ; ADR 0018).
 */
final class IndexerChamps implements CommandeInterface
{
    public function __construct(
        private readonly GestionChamps $gestion,
        private readonly CiblesChampsStock $cibles,
    ) {
    }

    public function nom(): string
    {
        return 'stock:indexer-champs';
    }

    public function description(): string
    {
        return 'Met à jour les index des champs personnalisés filtrables (objets et articles)';
    }

    public function executer(array $arguments, \Closure $ecrire): int
    {
        foreach ([$this->cibles->objets(), $this->cibles->articles()] as $cible) {
            $nombre = $this->gestion->synchroniserTout($cible);
            $ecrire(\sprintf('%s : %d champ(s) filtrable(s) indexé(s).', $cible->code(), $nombre));
        }

        return 0;
    }
}
