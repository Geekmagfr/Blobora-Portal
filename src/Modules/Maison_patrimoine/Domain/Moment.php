<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Moment d'une photo de chantier (SPECIFICATION §4.5.1). */
enum Moment: string
{
    case Avant = 'avant';
    case Pendant = 'pendant';
    case Apres = 'apres';
}
