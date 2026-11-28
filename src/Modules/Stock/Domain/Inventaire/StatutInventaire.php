<?php

declare(strict_types=1);

namespace Blobora\Modules\Stock\Domain\Inventaire;

enum StatutInventaire: string
{
    case EnCours = 'en_cours';
    case Clos = 'clos';
    case Annule = 'annule';
}
