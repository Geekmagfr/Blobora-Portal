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

    /** Voir l'annuaire des membres et gérer sa propre fiche (jamais le Lecteur). */
    public const ANNUAIRE_VOIR = 'adherents.annuaire.voir';

    /** Accord recueilli pour une personne sans compte, fiche d'un autre, retrait. */
    public const ANNUAIRE_GERER = 'adherents.annuaire.gerer';

    /** Tarifs et seuil « expire bientôt ». */
    public const CONFIGURER = 'adherents.configurer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        return [
            self::VOIR => 'adherents.permissions.voir',
            self::ADHERER => 'adherents.permissions.adherer',
            self::EXPORTER => 'adherents.permissions.exporter',
            self::ANNUAIRE_VOIR => 'adherents.permissions.annuaire_voir',
            self::ANNUAIRE_GERER => 'adherents.permissions.annuaire_gerer',
            self::CONFIGURER => 'adherents.permissions.configurer',
        ];
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Benevole->value => [self::VOIR, self::ADHERER, self::ANNUAIRE_VOIR],
            Role::Gestionnaire->value => [self::EXPORTER, self::ANNUAIRE_GERER],
        ];
    }
}
