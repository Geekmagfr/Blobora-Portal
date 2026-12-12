<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Domain;

/** Sorties d'un jouet (SPECIFICATION §4.2.6). */
enum TypeSortie: string
{
    case Donne = 'donne';
    case Vendu = 'vendu';
    case Archive = 'archive';
}
