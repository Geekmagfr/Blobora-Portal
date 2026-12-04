<?php

declare(strict_types=1);

namespace Blobora\Modules\Vetement\Domain;

/** Motifs d'archivage (liste fixe de Garde-Robe). Libellés : vetement.archivage.motifs.<valeur>. */
enum MotifArchivage: string
{
    case TropPetit = 'trop_petit';
    case Use = 'use';
    case Donne = 'donne';
    case Revendu = 'revendu';
    case HorsService = 'hors_service';
    case Autre = 'autre';
}
