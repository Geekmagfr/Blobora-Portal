<?php

declare(strict_types=1);

namespace Blobora\Modules\Vetement;

use Blobora\Core\Domain\Securite\Role;

/**
 * Permissions du module Vêtement (modules/vetement/SPECIFICATION.md §5). Les rôles de
 * Blobora remplacent les droits cochés compte par compte de Garde-Robe ; ce que
 * l'administrateur de Garde-Robe pouvait toujours faire revient aux gestionnaires.
 */
final class Permissions
{
    public const CONSULTER = 'vetement.consulter';

    public const CREER = 'vetement.creer';

    /** Modifier un vêtement, composer les ensembles et lots, déplacer un lot. */
    public const MODIFIER = 'vetement.modifier';

    /** Prêter (le retour reste au propriétaire, ou à qui supervise). */
    public const PRETER = 'vetement.preter';

    public const PERTE = 'vetement.perte';

    public const ARCHIVER = 'vetement.archiver';

    /** Mettre à la corbeille (restaurer et supprimer : corbeille du noyau, gestionnaires). */
    public const CORBEILLE = 'vetement.corbeille';

    /** Demander des vêtements (si le compte est un foyer). */
    public const DEMANDER = 'vetement.demander';

    /** Valider tout retour, répondre à toute demande ou l'annuler, voir toutes les demandes. */
    public const SUPERVISER = 'vetement.superviser';

    /** Foyers, enfants et listes. */
    public const GERER = 'vetement.gerer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        $libelles = [];
        foreach ([self::CONSULTER, self::CREER, self::MODIFIER, self::PRETER, self::PERTE, self::ARCHIVER, self::CORBEILLE, self::DEMANDER, self::SUPERVISER, self::GERER] as $p) {
            $libelles[$p] = 'vetement.permissions.'.substr($p, \strlen('vetement.'));
        }

        return $libelles;
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Lecteur->value => [self::CONSULTER],
            Role::Contributeur->value => [self::CREER, self::MODIFIER, self::PRETER, self::PERTE, self::ARCHIVER, self::CORBEILLE, self::DEMANDER],
            Role::Gestionnaire->value => [self::SUPERVISER, self::GERER],
        ];
    }
}
