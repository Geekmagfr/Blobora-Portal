<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Aide\Console;

use PortailAsso\Core\Kernel\Console\CommandeInterface;
use PortailAsso\Modules\Aide\Service\Verificateur;

/** `bin/console aide:verifier` : lancé par la CI et à la fin de chaque phase (CLAUDE.md §4). */
final class CommandeVerifier implements CommandeInterface
{
    public function __construct(private readonly Verificateur $verificateur)
    {
    }

    public function nom(): string
    {
        return 'aide:verifier';
    }

    public function description(): string
    {
        return 'aide:verifier [--strict]  Contrôle les articles d\'aide (en-têtes, liens, routes) ; --strict : les écrans sans article font aussi échouer';
    }

    public function executer(array $arguments, \Closure $ecrire): int
    {
        $resultat = $this->verificateur->verifier();
        foreach ($resultat['avertissements'] as $avertissement) {
            $ecrire('  avertissement : '.$avertissement);
        }
        foreach ($resultat['erreurs'] as $erreur) {
            $ecrire('  ERREUR : '.$erreur);
        }
        $ecrire(sprintf('%d article(s), %d erreur(s), %d avertissement(s).', $resultat['articles'], \count($resultat['erreurs']), \count($resultat['avertissements'])));
        $strict = \in_array('--strict', $arguments, true);

        return [] === $resultat['erreurs'] && (!$strict || [] === $resultat['avertissements']) ? 0 : 1;
    }
}
