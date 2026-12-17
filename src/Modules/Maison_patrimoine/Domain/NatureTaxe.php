<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Détail facultatif d'un prix TTC, recopié de la facture : le module ne fournit aucun taux (SPECIFICATION §8). */
enum NatureTaxe: string
{
    case Accise = 'accise';
    case Cta = 'cta';
    case Tva = 'tva';
    case Acheminement = 'acheminement';
    case Redevance = 'redevance';
    case Autre = 'autre';
}
