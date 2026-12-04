<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Domain;

/** Statut système d'un vêtement, distinct de son état d'usure (liste administrée). */
enum StatutVetement: string
{
    case Actif = 'actif';
    case Perdu = 'perdu';
    case Archive = 'archive';
}
