<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Domain;

/** Motifs d'archivage (liste fixe de Garde-Robe). Libellés : vestiaire_enfants.archivage.motifs.<valeur>. */
enum MotifArchivage: string
{
    case TropPetit = 'trop_petit';
    case Use = 'use';
    case Donne = 'donne';
    case Revendu = 'revendu';
    case HorsService = 'hors_service';
    case Autre = 'autre';
}
