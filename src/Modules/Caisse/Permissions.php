<?php

declare(strict_types=1);

namespace Blobora\Modules\Caisse;

use Blobora\Core\Domain\Securite\Role;

/** Permissions du module Caisse (modules/adherents/SPECIFICATION.md §6). */
final class Permissions
{
    /** Encaisser, voir ses encaissements, annuler les siens pendant 15 minutes. */
    public const ENCAISSER = 'caisse.encaisser';

    /** Liste complète, soldes, exports. */
    public const VOIR_TOUT = 'caisse.voir_tout';

    public const ANNULER = 'caisse.annuler';

    /** Remises en banque. */
    public const REMETTRE = 'caisse.remettre';

    /** Administration → Caisse : caisses, natures, comptes, seuil. */
    public const CONFIGURER = 'caisse.configurer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        return [
            self::ENCAISSER => 'caisse.permissions.encaisser',
            self::VOIR_TOUT => 'caisse.permissions.voir_tout',
            self::ANNULER => 'caisse.permissions.annuler',
            self::REMETTRE => 'caisse.permissions.remettre',
            self::CONFIGURER => 'caisse.permissions.configurer',
        ];
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Contributeur->value => [self::ENCAISSER],
            Role::Gestionnaire->value => [self::VOIR_TOUT, self::ANNULER, self::REMETTRE],
        ];
    }
}
