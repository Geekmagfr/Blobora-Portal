<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock;

use PortailAsso\Core\Domain\Securite\Role;

/** Permissions du module Stock (préfixe « stock. »). */
final class Permissions
{
    /** Familles, catégories et lieux : gestionnaire, décision du 20/11/2026. */
    public const REFERENTIELS_GERER = 'stock.referentiel.gerer';

    /** @return array<string, string> code => clé du libellé */
    public static function toutes(): array
    {
        return [
            self::REFERENTIELS_GERER => 'stock.permissions.referentiel_gerer',
        ];
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Gestionnaire->value => [self::REFERENTIELS_GERER],
        ];
    }
}
