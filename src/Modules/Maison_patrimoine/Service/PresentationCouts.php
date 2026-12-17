<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Modules\Maison_patrimoine\Domain\Bilan;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;

/** Textes d'un bilan pour les écrans : les gabarits n'ont ni calcul ni mise en forme à faire. */
final class PresentationCouts
{
    /** @return array<string, string|bool|null> */
    public static function bilan(Bilan $b): array
    {
        $ecart = $b->ecart();
        $dixiemes = $b->ecartDixiemes();

        return [
            'budget' => null === $b->budget ? null : Montant::afficher($b->budget),
            'attendu' => Montant::afficher($b->attendu),
            'facture' => Montant::afficher($b->facture),
            'paye' => Montant::afficher($b->paye),
            // Négatif : l'artisan a trop perçu ; le montant est alors montré sans signe, sous ce libellé (§4.4.2).
            'trop_percu' => $b->resteAPayer() < 0,
            'reste' => Montant::afficher(abs($b->resteAPayer())),
            'aides_percues' => Montant::afficher($b->aidesPercues),
            'aides_attendues' => $b->aidesAttendues > 0 ? Montant::afficher($b->aidesAttendues) : null,
            'net' => Montant::afficher($b->net()),
            'net_apres_aides' => $b->aidesAttendues > 0 ? Montant::afficher($b->netApresAides()) : null,
            'depassement' => null !== $ecart && $ecart > 0,
            'ecart' => null === $ecart ? null : ($ecart > 0 ? '+' : '').Montant::afficher($ecart),
            'ecart_pourcent' => null === $dixiemes ? null : ($dixiemes > 0 ? '+' : '').Montant::pourcentage($dixiemes),
        ];
    }
}
