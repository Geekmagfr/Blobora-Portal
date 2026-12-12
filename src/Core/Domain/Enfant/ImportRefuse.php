<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Enfant;

/**
 * Import refusé par le référentiel (ou aucun référentiel) : le message est une clé
 * de traduction, à afficher tel quel dans le rapport de l'appelant.
 */
final class ImportRefuse extends \RuntimeException
{
    /** @param array<string, string|int> $parametres */
    public function __construct(public readonly string $cle, public readonly array $parametres = [])
    {
        parent::__construct($cle);
    }
}
