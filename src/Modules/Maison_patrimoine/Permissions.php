<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine;

use Blobora\Core\Domain\Securite\Role;

/** Permissions du module Maison & Patrimoine (modules/maison_patrimoine/SPECIFICATION.md §13). */
final class Permissions
{
    /** Chantiers, jalons, photos et comparaisons — jamais un montant. */
    public const CONSULTER = 'maison_patrimoine.consulter';

    public const CREER = 'maison_patrimoine.creer';

    /** Fiches, jalons, photos et comparaisons. */
    public const MODIFIER = 'maison_patrimoine.modifier';

    /** Mettre à la corbeille (restaurer et supprimer : corbeille du noyau). */
    public const CORBEILLE = 'maison_patrimoine.corbeille';

    /** Voir et gérer tous les montants, et leur export. */
    public const FINANCES = 'maison_patrimoine.finances';

    /** Pièces, listes de valeurs et réglages. */
    public const GERER = 'maison_patrimoine.gerer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        $libelles = [];
        foreach ([self::CONSULTER, self::CREER, self::MODIFIER, self::CORBEILLE, self::FINANCES, self::GERER] as $p) {
            $libelles[$p] = 'maison_patrimoine.permissions.'.substr($p, \strlen('maison_patrimoine.'));
        }

        return $libelles;
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Lecteur->value => [self::CONSULTER],
            Role::Contributeur->value => [self::CREER, self::MODIFIER, self::CORBEILLE],
            Role::Gestionnaire->value => [self::FINANCES, self::GERER],
        ];
    }
}
