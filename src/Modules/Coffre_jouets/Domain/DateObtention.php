<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Domain;

/**
 * Date d'obtention d'un jouet (SPECIFICATION §4.2.2) : jour, mois et année, ou année
 * seule ; jamais dans le futur. Enregistrée au 1er du mois ou de l'année avec sa précision.
 */
final class DateObtention
{
    public const JOUR = 'jour';

    public const MOIS = 'mois';

    public const ANNEE = 'annee';

    /**
     * Lit « AAAA-MM-JJ », « AAAA-MM » ou « AAAA » ; null si vide.
     *
     * @return array{date: string, precision: string}|null
     *
     * @throws \InvalidArgumentException date invalide ou dans le futur
     */
    public static function lire(string $saisie, \DateTimeImmutable $aujourdhui): ?array
    {
        $texte = trim($saisie);
        if ('' === $texte) {
            return null;
        }
        if (1 === preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texte, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            [$date, $precision, $debut] = [$texte, self::JOUR, $texte];
        } elseif (1 === preg_match('/^(\d{4})-(\d{2})$/', $texte, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            [$date, $precision, $debut] = [$texte.'-01', self::MOIS, $texte.'-01'];
        } elseif (1 === preg_match('/^\d{4}$/', $texte)) {
            [$date, $precision, $debut] = [$texte.'-01-01', self::ANNEE, $texte.'-01-01'];
        } else {
            throw new \InvalidArgumentException('date');
        }
        if ((int) substr($date, 0, 4) < 1900 || $debut > $aujourdhui->format('Y-m-d')) {
            throw new \InvalidArgumentException('date');
        }

        return ['date' => $date, 'precision' => $precision];
    }

    /** Saisie à réafficher selon la précision. */
    public static function saisie(?string $date, ?string $precision): string
    {
        if (null === $date) {
            return '';
        }

        return match ($precision) {
            self::ANNEE => substr($date, 0, 4),
            self::MOIS => substr($date, 0, 7),
            default => substr($date, 0, 10),
        };
    }

    /** Année d'obtention, ou null. */
    public static function annee(?string $date): ?int
    {
        return null === $date ? null : (int) substr($date, 0, 4);
    }
}
