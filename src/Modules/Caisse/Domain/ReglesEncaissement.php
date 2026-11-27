<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Domain;

/** Règles d'un encaissement (modules/adherents/SPECIFICATION.md §3.1, §3.2). */
final class ReglesEncaissement
{
    /** Rattrapage d'un oubli : jusqu'à 30 jours en arrière. */
    public const JOURS_RATTRAPAGE = 30;

    /** Un bénévole annule lui-même son encaissement pendant 15 minutes. */
    public const MINUTES_ANNULATION_AUTEUR = 15;

    public const COMMENTAIRE_MAX = 500;

    /** @return array{0: ?\DateTimeImmutable, 1: ?string} date, clé d'erreur */
    public static function date(mixed $saisie, \DateTimeImmutable $aujourdhui): array
    {
        if (null === $saisie || '' === $saisie) {
            return [$aujourdhui, null];
        }
        if (!\is_string($saisie) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $saisie)) {
            return [null, 'caisse.erreurs.date'];
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie);
        if (false === $date || $date->format('Y-m-d') !== $saisie) {
            return [null, 'caisse.erreurs.date'];
        }
        if ($date > $aujourdhui) {
            return [null, 'caisse.erreurs.date_future'];
        }
        if ($date < $aujourdhui->modify('-'.self::JOURS_RATTRAPAGE.' days')) {
            return [null, 'caisse.erreurs.date_ancienne'];
        }

        return [$date, null];
    }

    /** Texte facultatif nettoyé, null si vide ; false si trop long. */
    public static function texte(mixed $saisie, int $max): string|false|null
    {
        $texte = \is_string($saisie) ? trim($saisie) : '';
        if ('' === $texte) {
            return null;
        }

        return mb_strlen($texte) > $max ? false : $texte;
    }

    /** L'auteur peut-il encore annuler lui-même ? */
    public static function annulableParAuteur(\DateTimeImmutable $creeLe, \DateTimeImmutable $maintenant): bool
    {
        return $maintenant <= $creeLe->modify('+'.self::MINUTES_ANNULATION_AUTEUR.' minutes');
    }
}
