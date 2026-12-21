<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Types de sinistre (SPECIFICATION §7). */
enum TypeSinistre: string
{
    case Inondation = 'inondation';
    case DegatDesEaux = 'degat_des_eaux';
    case Incendie = 'incendie';
    case Tempete = 'tempete';
    case Grele = 'grele';
    case Panne = 'panne';
    case Autre = 'autre';
}
