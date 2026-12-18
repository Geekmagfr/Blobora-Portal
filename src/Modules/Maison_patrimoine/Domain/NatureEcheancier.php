<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Échéancier du prêt, ou de l'assurance quand elle est séparée (SPECIFICATION §9.1). */
enum NatureEcheancier: string
{
    case Pret = 'pret';
    case Assurance = 'assurance';
}
