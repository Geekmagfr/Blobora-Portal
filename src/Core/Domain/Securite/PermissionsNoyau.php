<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Securite;

/** Permissions déclarées par le noyau ; les modules ajoutent les leurs (préfixe du module). */
final class PermissionsNoyau
{
    /** Gérer son propre compte (changer son mot de passe). */
    public const COMPTE_PERSONNEL = 'core.compte.personnel';

    public const UTILISATEURS_GERER = 'core.utilisateur.gerer';

    public const PARAMETRES_GERER = 'core.parametre.gerer';

    public const JOURNAL_CONSULTER = 'core.journal.consulter';

    /** Listes de valeurs (états, destinations, qualités…) : gestionnaire, décision du 20/11/2026. */
    public const LISTES_GERER = 'core.liste.gerer';

    /** @return array<string, string> code => clé de traduction du libellé */
    public static function toutes(): array
    {
        return [
            self::COMPTE_PERSONNEL => 'core.permissions.compte_personnel',
            self::UTILISATEURS_GERER => 'core.permissions.utilisateur_gerer',
            self::PARAMETRES_GERER => 'core.permissions.parametre_gerer',
            self::JOURNAL_CONSULTER => 'core.permissions.journal_consulter',
            self::LISTES_GERER => 'core.permissions.liste_gerer',
        ];
    }

    /**
     * Matrice du noyau : rôle → permissions accordées à partir de ce rôle.
     * La hiérarchie (Policy) étend chaque ligne aux rôles supérieurs.
     *
     * @return array<string, list<string>>
     */
    public static function matrice(): array
    {
        return [
            Role::Lecteur->value => [self::COMPTE_PERSONNEL],
            Role::Gestionnaire->value => [self::LISTES_GERER],
            Role::Admin->value => [self::UTILISATEURS_GERER, self::PARAMETRES_GERER, self::JOURNAL_CONSULTER],
        ];
    }
}
