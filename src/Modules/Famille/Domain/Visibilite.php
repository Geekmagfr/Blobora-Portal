<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Domain;

/**
 * Règle de visibilité du référentiel (docs/specifications/referentiel-enfants.md §3.3) :
 * qui gère le référentiel voit tous les enfants ; sinon, un compte voit les enfants
 * auxquels il est rattaché et celui dont il est le compte personnel. Un compte
 * anonymisé ne voit rien.
 */
final class Visibilite
{
    /** @param list<int> $rattaches */
    public static function peutVoir(array $rattaches, ?int $compteEnfant, int $utilisateurId, bool $gere, bool $anonymise = false): bool
    {
        if ($anonymise) {
            return false;
        }

        return $gere || $compteEnfant === $utilisateurId || \in_array($utilisateurId, $rattaches, true);
    }

    /**
     * Un parent (sans gérer le référentiel) modifie seulement les enfants auxquels
     * il est rattaché ; l'enfant lui-même ne modifie pas sa fiche.
     *
     * @param list<int> $rattaches
     */
    public static function peutModifier(array $rattaches, int $utilisateurId, bool $gere): bool
    {
        return $gere || \in_array($utilisateurId, $rattaches, true);
    }

    /** Désignation d'un enfant dans le journal et les messages techniques : jamais son prénom. */
    public static function code(int $id): string
    {
        return 'E-'.$id;
    }
}
