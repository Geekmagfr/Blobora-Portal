<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite;

use Blobora\Core\Domain\Securite\Role;

final class Permissions
{
    public const CONSULTER = 'coparentalite.consulter';
    public const CREER = 'coparentalite.creer';
    public const GERER = 'coparentalite.gerer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        return [self::CONSULTER => 'coparentalite.permissions.consulter', self::CREER => 'coparentalite.permissions.creer', self::GERER => 'coparentalite.permissions.gerer'];
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [Role::Lecteur->value => [self::CONSULTER], Role::Contributeur->value => [self::CONSULTER, self::CREER], Role::Gestionnaire->value => [self::CONSULTER, self::CREER, self::GERER]];
    }
}
