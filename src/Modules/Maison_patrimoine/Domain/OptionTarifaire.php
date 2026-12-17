<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

enum OptionTarifaire: string
{
    case Base = 'base';
    case HeuresPleines = 'heures_pleines';
    case HeuresCreuses = 'heures_creuses';
}
