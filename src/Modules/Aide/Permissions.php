<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Aide;

use PortailAsso\Core\Domain\Securite\Role;

/** Permissions du module Aide (modules/aide/SPECIFICATION.md §7.1). */
final class Permissions
{
    /** Centre d'aide et bouton Aide : tous les rôles, à partir de Lecteur. */
    public const CONSULTER = 'aide.consulter';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        return [
            self::CONSULTER => 'aide.permissions.consulter',
        ];
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Lecteur->value => [self::CONSULTER],
        ];
    }
}
