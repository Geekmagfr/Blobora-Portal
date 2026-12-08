<?php

declare(strict_types=1);

namespace Blobora\Modules\Git;

use Blobora\Core\Domain\Securite\Role;

/** Permissions du module Gestion Git (préfixe « git. »). */
final class Permissions
{
    public const CONSULTER = 'git.consulter';

    public const DIAGNOSTIQUER = 'git.diagnostiquer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        return [
            self::CONSULTER => 'git.permissions.consulter',
            self::DIAGNOSTIQUER => 'git.permissions.diagnostiquer',
        ];
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Admin->value => [self::CONSULTER, self::DIAGNOSTIQUER],
        ];
    }
}
