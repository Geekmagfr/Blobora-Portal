<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Domain;

/** Motifs courants, exprimés en jours civils et non en semaines ISO. */
final class RythmesStandards
{
    /** @return array<string, list<array{parent: string, jours: int, heure_passage: string}>> */
    public static function tous(string $heurePassage = '16:45'): array
    {
        return [
            'semaine_semaine' => self::segments([['a', 7], ['b', 7]], $heurePassage),
            'deux_deux_trois' => self::segments([['a', 2], ['b', 2], ['a', 3], ['b', 2], ['a', 2], ['b', 3]], $heurePassage),
            'deux_deux_cinq_cinq' => self::segments([['a', 2], ['b', 2], ['a', 5], ['b', 5]], $heurePassage),
            'trois_quatre_quatre_trois' => self::segments([['a', 3], ['b', 4], ['a', 4], ['b', 3]], $heurePassage),
            'weekend_alterne' => self::segments([['a', 5], ['b', 2], ['a', 5], ['b', 2]], $heurePassage),
        ];
    }

    /**
     * @param list<array{0: string, 1: int}> $durees
     *
     * @return list<array{parent: string, jours: int, heure_passage: string}>
     */
    private static function segments(array $durees, string $heurePassage): array
    {
        return array_map(static fn (array $s): array => ['parent' => $s[0], 'jours' => $s[1], 'heure_passage' => $heurePassage], $durees);
    }
}
