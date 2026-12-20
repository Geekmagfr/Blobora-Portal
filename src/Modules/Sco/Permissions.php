<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco;

use Blobora\Core\Domain\Securite\Role;

/** Permissions du module Vie scolaire (modules/sco/SPECIFICATION.md §11). */
final class Permissions
{
    /** Planning, devoirs, fournitures et signalements des enfants visibles ; « Fait » de ses propres devoirs pour le compte d'un enfant. */
    public const CONSULTER = 'sco.consulter';

    public const CREER = 'sco.creer';

    /** Modifier, cocher « Fait », régler l'accès d'un enfant rattaché. */
    public const MODIFIER = 'sco.modifier';

    /** Mettre une inscription à la corbeille (restaurer et supprimer : corbeille du noyau). */
    public const CORBEILLE = 'sco.corbeille';

    /** Années, heure du rappel, réglages ; accès de tous les enfants. */
    public const GERER = 'sco.gerer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        $libelles = [];
        foreach ([self::CONSULTER, self::CREER, self::MODIFIER, self::CORBEILLE, self::GERER] as $p) {
            $libelles[$p] = 'sco.permissions.'.substr($p, \strlen('sco.'));
        }

        return $libelles;
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Lecteur->value => [self::CONSULTER],
            Role::Contributeur->value => [self::CREER, self::MODIFIER, self::CORBEILLE],
            Role::Gestionnaire->value => [self::GERER],
        ];
    }
}
