<?php

declare(strict_types=1);

namespace Blobora\Modules\Cloud\Domain;

/**
 * Heure du serveur affichée par la maquette Launcher (CLD-20).
 *
 * Même réponse que `/api/clock` du serveur de la maquette Automotive : heure HH:MM,
 * jour de la semaine et mode jour/nuit (nuit de 20 h à 6 h), délai jusqu'à la minute suivante.
 */
final class HorlogeLauncher
{
    private const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];

    /** @return array{time: string, date: string, nextRefreshMs: int} */
    public static function instantane(\DateTimeImmutable $maintenant): array
    {
        $heure = (int) $maintenant->format('G');
        $moment = ($heure >= 20 || $heure < 6) ? 'nuit' : 'jour';
        $ecouleMs = (int) $maintenant->format('s') * 1000 + intdiv((int) $maintenant->format('u'), 1000);

        return [
            'time' => $maintenant->format('H:i'),
            'date' => self::JOURS[(int) $maintenant->format('N') - 1].' · mode '.$moment,
            'nextRefreshMs' => max(1000, 60000 - $ecouleMs),
        ];
    }
}
