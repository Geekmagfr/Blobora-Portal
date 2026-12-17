<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Nature d'une garantie ; elle n'impose aucune durée, la saisie fait foi. */
enum NatureGarantie: string
{
    case Constructeur = 'constructeur';
    case Conformite = 'conformite';
    case Commerciale = 'commerciale';
    case ParfaitAchevement = 'parfait_achevement';
    case BonFonctionnement = 'bon_fonctionnement';
    case Decennale = 'decennale';
    case Autre = 'autre';
}
