<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/** Rôle d'un adulte de l'école identifié en texte sur une photo de classe. */
enum RoleAdulte: string
{
    case Atsem = 'atsem';
    case Aesh = 'aesh';
    case Autre = 'autre';
}
