<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Domain;

/** Âge lisible à partir d'une date de naissance : [clé de traduction, nombre]. */
final class Age
{
    /** @return array{0: string, 1: int}|null « vestiaire_enfants.age.ans », 2 */
    public static function depuis(?\DateTimeImmutable $naissance, \DateTimeImmutable $aujourdhui): ?array
    {
        if (null === $naissance || $naissance > $aujourdhui) {
            return null;
        }
        $ecart = $naissance->diff($aujourdhui);
        if ($ecart->y >= 2) {
            return ['vestiaire_enfants.age.ans', $ecart->y];
        }
        $mois = $ecart->y * 12 + $ecart->m;

        return $mois >= 1 ? ['vestiaire_enfants.age.mois', $mois] : ['vestiaire_enfants.age.jours', (int) $ecart->d];
    }
}
