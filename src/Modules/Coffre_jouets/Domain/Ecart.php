<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Domain;

/**
 * Écart entre le prix indicatif et le prix d'acquisition (SPECIFICATION §4.2.2) :
 * calculé, jamais saisi, seulement si les deux prix sont connus. Positif : économie.
 */
final class Ecart
{
    /** @return array{montant: int, pourcentage: ?int}|null centimes et pourcentage du prix indicatif (arrondi à l'unité) */
    public static function calculer(?int $indicatif, ?int $acquisition): ?array
    {
        if (null === $indicatif || null === $acquisition) {
            return null;
        }
        $montant = $indicatif - $acquisition;

        return ['montant' => $montant, 'pourcentage' => $indicatif > 0 ? (int) round($montant * 100 / $indicatif) : null];
    }
}
