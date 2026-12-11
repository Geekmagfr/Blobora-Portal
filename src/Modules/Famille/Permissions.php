<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille;

use Blobora\Core\Domain\Securite\Role;

/** Permissions du module Famille (modules/famille/SPECIFICATION.md §5). */
final class Permissions
{
    /** Voir les enfants visibles (règle du référentiel : rattachés, ou le sien). */
    public const CONSULTER = 'famille.consulter';

    /** Ajouter un enfant, modifier, rattacher, archiver et mettre à la corbeille ses enfants. */
    public const ENFANTS = 'famille.enfants';

    /** Tous les enfants, tous les rattachements, compte de l'enfant. */
    public const GERER = 'famille.gerer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        $libelles = [];
        foreach ([self::CONSULTER, self::ENFANTS, self::GERER] as $p) {
            $libelles[$p] = 'famille.permissions.'.substr($p, \strlen('famille.'));
        }

        return $libelles;
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Lecteur->value => [self::CONSULTER],
            Role::Contributeur->value => [self::ENFANTS],
            Role::Gestionnaire->value => [self::GERER],
        ];
    }
}
