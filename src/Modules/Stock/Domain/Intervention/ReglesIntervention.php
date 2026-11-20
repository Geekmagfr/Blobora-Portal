<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Intervention;

/**
 * Règles d'une intervention (SPECIFICATION.md §10) : saisie, clôture, temps passé.
 */
final class ReglesIntervention
{
    public const LONGUEUR_DESCRIPTION = 5000;

    public const LONGUEUR_COMMENTAIRE = 2000;

    /** 99 h 59 au plus : au-delà, c'est une erreur de saisie. */
    public const TEMPS_MAX = 5999;

    /**
     * @param array<string, mixed> $saisie type, priorite, description, bloquante (case), date_prevue
     *
     * @return array{0: ?SaisieIntervention, 1: array<string, string>}
     */
    public static function valider(array $saisie): array
    {
        $erreurs = [];
        $type = self::entier($saisie['type'] ?? null);
        if (0 === $type) {
            $erreurs['type'] = 'stock.interventions.erreurs.type';
        }
        $priorite = self::entier($saisie['priorite'] ?? null);
        if (0 === $priorite) {
            $erreurs['priorite'] = 'stock.interventions.erreurs.priorite';
        }
        $description = self::texte($saisie['description'] ?? null);
        if ('' === $description) {
            $erreurs['description'] = 'stock.interventions.erreurs.description';
        } elseif (mb_strlen($description) > self::LONGUEUR_DESCRIPTION) {
            $erreurs['description'] = 'stock.interventions.erreurs.trop_long';
        }
        $date = null;
        $texteDate = self::texte($saisie['date_prevue'] ?? null);
        if ('' !== $texteDate) {
            $date = self::date($texteDate);
            if (null === $date) {
                $erreurs['date_prevue'] = 'stock.interventions.erreurs.date';
            }
        }
        if ([] !== $erreurs) {
            return [null, $erreurs];
        }

        return [new SaisieIntervention($type, $priorite, $description, self::coche($saisie['bloquante'] ?? null), $date), []];
    }

    /**
     * Temps passé saisi en minutes (« 90 »), en heures et minutes (« 1h30 », « 1 h », « 1:30 ») ou vide.
     *
     * @return array{0: ?int, 1: ?string} minutes, ou clé d'erreur
     */
    public static function tempsPasse(mixed $saisie): array
    {
        $texte = mb_strtolower(str_replace(' ', '', self::texte($saisie)));
        if ('' === $texte) {
            return [null, null];
        }
        if (1 === preg_match('/^(\d{1,4})(?:min|mn|m)?$/', $texte, $m)) {
            $minutes = (int) $m[1];
        } elseif (1 === preg_match('/^(\d{1,2})(?:h|:)(\d{1,2})?(?:min|mn|m)?$/', $texte, $m) && (int) ($m[2] ?? 0) < 60) {
            $minutes = (int) $m[1] * 60 + (int) ($m[2] ?? 0);
        } else {
            return [null, 'stock.interventions.erreurs.temps'];
        }

        return $minutes > self::TEMPS_MAX ? [null, 'stock.interventions.erreurs.temps'] : [$minutes, null];
    }

    /** « 1 h 30 », « 45 min ». */
    public static function formaterTemps(?int $minutes): string
    {
        if (null === $minutes) {
            return '';
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return match (true) {
            0 === $h => $m.' min',
            0 === $m => $h.' h',
            default => $h.' h '.str_pad((string) $m, 2, '0', \STR_PAD_LEFT),
        };
    }

    public static function texte(mixed $valeur): string
    {
        return \is_string($valeur) ? trim(str_replace("\r\n", "\n", $valeur)) : '';
    }

    private static function entier(mixed $valeur): int
    {
        return \is_string($valeur) && ctype_digit($valeur) ? (int) $valeur : (\is_int($valeur) ? $valeur : 0);
    }

    private static function coche(mixed $valeur): bool
    {
        return \in_array($valeur, ['1', 'on', 1, true], true);
    }

    private static function date(string $saisie): ?\DateTimeImmutable
    {
        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $saisie)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie);

        return false === $date || $date->format('Y-m-d') !== $saisie ? null : $date;
    }
}
