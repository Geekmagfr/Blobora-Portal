<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Bilan d'assurance d'un sinistre, en centimes (SPECIFICATION §7) :
 * reste à charge = dépenses de réparation − indemnisations perçues. Une indemnisation annoncée
 * mais pas encore perçue est montrée à part et n'entre pas dans le reste à charge.
 */
final class BilanSinistre
{
    /**
     * @param list<array{nature: string, montant: int, percue: bool}> $montants
     *
     * @return array{depenses: int, percues: int, attendues: int, reste: int}
     */
    public static function calculer(array $montants): array
    {
        $b = ['depenses' => 0, 'percues' => 0, 'attendues' => 0];
        foreach ($montants as $m) {
            if ('depense' === $m['nature']) {
                $b['depenses'] += $m['montant'];
            } elseif ($m['percue']) {
                $b['percues'] += $m['montant'];
            } else {
                $b['attendues'] += $m['montant'];
            }
        }

        return $b + ['reste' => $b['depenses'] - $b['percues']];
    }
}
