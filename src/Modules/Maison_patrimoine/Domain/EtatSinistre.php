<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * États d'un sinistre, dans l'ordre habituel (SPECIFICATION §7). Chacun reste choisissable :
 * un sinistre sans déclaration passe d'Ouvert à Clos, un dossier rouvert revient en arrière.
 */
enum EtatSinistre: string
{
    case Ouvert = 'ouvert';
    case Declare = 'declare';
    case Expertise = 'expertise';
    case Indemnise = 'indemnise';
    case Clos = 'clos';

    public function enCours(): bool
    {
        return self::Clos !== $this;
    }
}
