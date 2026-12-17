<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Validité des tarifs (SPECIFICATION §8) : pour une même énergie et une même option, un tarif
 * court de sa date d'effet jusqu'à la veille du suivant. Les périodes se suivent donc sans
 * trou ni chevauchement ; seule la dernière reste ouverte.
 */
final class GrilleTarifs
{
    /**
     * Ajoute `jusqu_au` (veille du tarif suivant, ou null) à chaque tarif.
     *
     * @param list<array<string, mixed>> $tarifs avec energie, option_tarifaire, date_effet
     *
     * @return list<array<string, mixed>> triés par énergie, option, puis date d'effet décroissante
     */
    public static function periodes(array $tarifs): array
    {
        usort($tarifs, static fn (array $a, array $b): int => [self::rangEnergie((string) $a['energie']), self::rangOption((string) $a['option_tarifaire']), (string) $b['date_effet']]
            <=> [self::rangEnergie((string) $b['energie']), self::rangOption((string) $b['option_tarifaire']), (string) $a['date_effet']]);
        $suivant = [];
        $resultat = [];
        foreach ($tarifs as $t) {
            $cle = (string) $t['energie'].'/'.(string) $t['option_tarifaire'];
            $t['jusqu_au'] = isset($suivant[$cle]) ? (new \DateTimeImmutable($suivant[$cle]))->modify('-1 day')->format('Y-m-d') : null;
            $suivant[$cle] = (string) $t['date_effet'];
            $resultat[] = $t;
        }

        return $resultat;
    }

    /**
     * Tarif en vigueur à une date pour une énergie et une option ; null avant le premier.
     *
     * @param list<array<string, mixed>> $tarifs avec energie, option_tarifaire, date_effet
     *
     * @return array<string, mixed>|null
     */
    public static function enVigueur(array $tarifs, Energie $energie, OptionTarifaire $option, string $date): ?array
    {
        $retenu = null;
        foreach ($tarifs as $t) {
            if ($t['energie'] === $energie->value && $t['option_tarifaire'] === $option->value && $t['date_effet'] <= $date
                && (null === $retenu || $t['date_effet'] > $retenu['date_effet'])) {
                $retenu = $t;
            }
        }

        return $retenu;
    }

    private static function rangEnergie(string $energie): int
    {
        return (int) array_search(Energie::from($energie), Energie::cases(), true);
    }

    private static function rangOption(string $option): int
    {
        return (int) array_search(OptionTarifaire::from($option), OptionTarifaire::cases(), true);
    }
}
