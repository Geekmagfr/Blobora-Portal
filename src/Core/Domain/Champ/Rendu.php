<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Champ;

/**
 * Mise en forme des valeurs des champs personnalisés, la même pour toutes les
 * fiches (ARCHITECTURE.md §7) : consultation, journal, export. Les gabarits
 * `composants/champs_perso_*.html.twig` s'appuient dessus.
 */
final class Rendu
{
    /**
     * Texte lisible d'une valeur, ou null si elle est vide.
     *
     * @param \Closure(TypeChamp, int): ?string $libelleReference nom d'un tiers ou d'un lieu
     */
    public static function texte(DefinitionChamp $d, mixed $valeur, \Closure $libelleReference, bool $pourExport = false): ?string
    {
        if (null === $valeur || '' === $valeur || [] === $valeur) {
            return null;
        }
        $unite = null === $d->unite ? '' : ' '.$d->unite;

        return match ($d->type) {
            TypeChamp::Nombre => ($pourExport ? self::nombreBrut($valeur) : self::nombre($valeur, null)).($pourExport ? '' : $unite),
            TypeChamp::Montant => $pourExport ? number_format(self::flottant($valeur), 2, '.', '') : self::nombre($valeur, 2).' €',
            TypeChamp::Date => $pourExport ? self::chaine($valeur) : self::date(self::chaine($valeur), '!Y-m-d', 'd/m/Y'),
            TypeChamp::DateHeure => $pourExport ? self::chaine($valeur) : self::date(self::chaine($valeur), '!Y-m-d H:i', 'd/m/Y H:i'),
            TypeChamp::Booleen => 1 === $valeur || true === $valeur || '1' === $valeur ? 'oui' : 'non',
            TypeChamp::Multi => implode(', ', array_map(self::chaine(...), \is_array($valeur) ? $valeur : [$valeur])),
            TypeChamp::Tiers, TypeChamp::Lieu => \is_int($valeur) ? ($libelleReference($d->type, $valeur) ?? '#'.$valeur) : self::chaine($valeur),
            default => self::chaine($valeur),
        };
    }

    /**
     * Valeur notée dans le journal : comme à l'écran, sauf les tiers, notés par
     * leur numéro (« T-12 »), jamais par leur nom (ADR 0016).
     *
     * @param \Closure(TypeChamp, int): ?string $libelleReference
     */
    public static function journal(DefinitionChamp $d, mixed $valeur, \Closure $libelleReference): ?string
    {
        if (TypeChamp::Tiers === $d->type && \is_int($valeur)) {
            return 'T-'.$valeur;
        }

        return self::texte($d, $valeur, $libelleReference, true);
    }

    /**
     * Texte ajouté à la recherche en texte intégral (§14) : champs textuels seulement.
     *
     * @param list<DefinitionChamp> $definitions
     * @param array<string, mixed> $valeurs
     */
    public static function texteRecherche(array $definitions, array $valeurs): string
    {
        $morceaux = [];
        foreach ($definitions as $d) {
            if ($d->type->estTextuel() && isset($valeurs[$d->code])) {
                $morceaux[] = \is_array($valeurs[$d->code]) ? implode(' ', array_map(self::chaine(...), $valeurs[$d->code])) : self::chaine($valeurs[$d->code]);
            }
        }

        return implode(' ', $morceaux);
    }

    /** Nombre à la française : « 1 234,5 ». */
    public static function nombre(mixed $valeur, ?int $decimales): string
    {
        $nombre = self::flottant($valeur);
        if (null === $decimales) {
            $decimales = str_contains(self::nombreBrut($valeur), '.') ? \strlen(substr(self::nombreBrut($valeur), (int) strpos(self::nombreBrut($valeur), '.') + 1)) : 0;
        }

        return number_format($nombre, $decimales, ',', "\u{202f}");
    }

    private static function nombreBrut(mixed $valeur): string
    {
        if (\is_int($valeur)) {
            return (string) $valeur;
        }
        $texte = rtrim(rtrim(number_format(self::flottant($valeur), 4, '.', ''), '0'), '.');

        return '' === $texte || '-0' === $texte ? '0' : $texte;
    }

    private static function flottant(mixed $valeur): float
    {
        return is_numeric($valeur) ? (float) $valeur : 0.0;
    }

    private static function chaine(mixed $valeur): string
    {
        return \is_scalar($valeur) ? (string) $valeur : '';
    }

    private static function date(string $valeur, string $format, string $sortie): string
    {
        $date = \DateTimeImmutable::createFromFormat($format, $valeur);

        return false === $date ? $valeur : $date->format($sortie);
    }
}
