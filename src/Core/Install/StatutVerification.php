<?php

declare(strict_types=1);

namespace Blobora\Core\Install;

enum StatutVerification: string
{
    case Ok = 'ok';
    /** Signalé, mais n'empêche pas l'installation. */
    case Avertissement = 'avertissement';
    /** Empêche de continuer. */
    case Bloquant = 'bloquant';
}
