<?php

declare(strict_types=1);

namespace Blobora\Modules\Wiki;

use Blobora\Core\Domain\Securite\Role;

/** Permissions du module Wiki (modules/wiki/SPECIFICATION.md §3). */
final class Permissions
{
    /** Page « Wiki » (BookStack dans le portail) : contributeur et au-delà. */
    public const ACCEDER = 'wiki.acceder';

    /** Administration › Wiki : administrateur. */
    public const CONFIGURER = 'wiki.configurer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        return [
            self::ACCEDER => 'wiki.permissions.acceder',
            self::CONFIGURER => 'wiki.permissions.configurer',
        ];
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Contributeur->value => [self::ACCEDER],
        ];
    }
}
