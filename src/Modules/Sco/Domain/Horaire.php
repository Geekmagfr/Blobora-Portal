<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/** Heures « HH:MM » de la journée, comparées en minutes. */
final class Horaire
{
    /** Lit « HH:MM » ou « HH:MM:SS » (colonnes TIME) ; null si vide, exception si invalide. */
    public static function lire(?string $texte): ?string
    {
        $texte = trim((string) $texte);
        if ('' === $texte) {
            return null;
        }
        if (1 !== preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $texte, $m)) {
            throw new \InvalidArgumentException('Heure invalide : '.$texte);
        }

        return $m[1].':'.$m[2];
    }

    public static function minutes(string $heure): int
    {
        $h = self::lire($heure) ?? throw new \InvalidArgumentException('Heure vide');

        return (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2);
    }

    /** Deux plages [début, fin[ se chevauchent-elles ? Des plages qui se touchent ne se chevauchent pas. */
    public static function chevauchent(string $debut1, string $fin1, string $debut2, string $fin2): bool
    {
        return self::minutes($debut1) < self::minutes($fin2) && self::minutes($debut2) < self::minutes($fin1);
    }
}
