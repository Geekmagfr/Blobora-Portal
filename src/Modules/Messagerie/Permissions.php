<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Messagerie;

use PortailAsso\Core\Domain\Securite\Role;

/** Permissions du module Messagerie (modules/messagerie/SPECIFICATION.md §5). */
final class Permissions
{
    /** Lien « Messagerie » du menu : bénévole et au-delà. */
    public const ACCEDER = 'messagerie.acceder';

    /** Paramètres → Messagerie : administrateur. */
    public const CONFIGURER = 'messagerie.configurer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        return [
            self::ACCEDER => 'messagerie.permissions.acceder',
            self::CONFIGURER => 'messagerie.permissions.configurer',
        ];
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Benevole->value => [self::ACCEDER],
        ];
    }
}
