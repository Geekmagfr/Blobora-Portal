<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents;

use PortailAsso\Core\Domain\Securite\Role;

/** Permissions du module Adhérents (modules/adherents/SPECIFICATION.md §6). */
final class Permissions
{
    /** Liste, statut, « à renouveler ». */
    public const VOIR = 'adherents.voir';

    /** Adhérer ou renouveler (encaisse la cotisation). */
    public const ADHERER = 'adherents.adherer';

    public const EXPORTER = 'adherents.exporter';

    /** Tarifs et seuil « expire bientôt ». */
    public const CONFIGURER = 'adherents.configurer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        return [
            self::VOIR => 'adherents.permissions.voir',
            self::ADHERER => 'adherents.permissions.adherer',
            self::EXPORTER => 'adherents.permissions.exporter',
            self::CONFIGURER => 'adherents.permissions.configurer',
        ];
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Benevole->value => [self::VOIR, self::ADHERER],
            Role::Gestionnaire->value => [self::EXPORTER],
        ];
    }
}
