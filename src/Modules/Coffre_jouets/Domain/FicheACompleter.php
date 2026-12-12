<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Domain;

/**
 * Fiche « à compléter » (SPECIFICATION §4.2.3) : il lui manque à la fois une photo, une
 * catégorie, un prix d'acquisition et une origine (proche ou « Achat direct »). La marque
 * disparaît dès que l'un de ces renseignements est fourni.
 */
final class FicheACompleter
{
    public static function estACompleter(bool $aUnePhoto, bool $aUneCategorie, bool $aUnPrix, bool $aUneOrigine): bool
    {
        return !$aUnePhoto && !$aUneCategorie && !$aUnPrix && !$aUneOrigine;
    }
}
