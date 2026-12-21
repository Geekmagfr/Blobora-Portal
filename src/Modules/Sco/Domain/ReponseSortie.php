<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/** Quand une sortie attend-elle encore la réponse d'un parent (SPECIFICATION §9, « À faire ») ? */
final class ReponseSortie
{
    /**
     * Sans réponse, la sortie est attendue jusqu'à la date limite incluse, ou jusqu'à la veille de la sortie sans date limite.
     */
    public static function attendue(string $jour, ?string $reponseAvant, bool $aRepondu, string $aujourdhui): bool
    {
        if ($aRepondu) {
            return false;
        }

        return null === $reponseAvant ? $aujourdhui < $jour : $aujourdhui <= min($reponseAvant, $jour);
    }

    /** Un parent peut répondre ou changer d'avis jusqu'au jour de la sortie inclus, même après la date limite. */
    public static function ouverte(string $jour, string $aujourdhui): bool
    {
        return $aujourdhui <= $jour;
    }
}
