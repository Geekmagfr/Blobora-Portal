<?php

declare(strict_types=1);

namespace Blobora\Modules\Cloud;

use Blobora\Core\Domain\Securite\Role;

/** Permissions de Blobora Auto Cloud ; elles ne donnent accès à aucune donnée véhicule. */
final class Permissions
{
    public const ACCEDER = 'cloud.acceder';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        return [self::ACCEDER => 'cloud.permissions.acceder'];
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [Role::Contributeur->value => [self::ACCEDER]];
    }
}
