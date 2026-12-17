<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Index cumulé lu sur le compteur, ou consommation du jour (SPECIFICATION §10.1). */
enum ModeReleve: string
{
    case Index = 'index';
    case Consommation = 'consommation';
}
