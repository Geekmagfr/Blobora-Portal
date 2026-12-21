<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Plans paramétrables qu'un cahier des charges sait calculer (SPECIFICATION §4.8). */
enum PlanCahier: string
{
    case Abri = 'abri';
}
