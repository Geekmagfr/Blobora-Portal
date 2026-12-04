<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants;

use Blobora\Core\Domain\Securite\Role;

/**
 * Permissions du module Vestiaire des enfants (modules/vestiaire_enfants/SPECIFICATION.md §5). Les rôles de
 * Blobora remplacent les droits cochés compte par compte de Garde-Robe ; ce que
 * l'administrateur de Garde-Robe pouvait toujours faire revient aux gestionnaires.
 */
final class Permissions
{
    public const CONSULTER = 'vestiaire_enfants.consulter';

    public const CREER = 'vestiaire_enfants.creer';

    /** Modifier un vêtement, composer les ensembles et lots, déplacer un lot. */
    public const MODIFIER = 'vestiaire_enfants.modifier';

    /** Prêter (le retour reste au propriétaire, ou à qui supervise). */
    public const PRETER = 'vestiaire_enfants.preter';

    public const PERTE = 'vestiaire_enfants.perte';

    public const ARCHIVER = 'vestiaire_enfants.archiver';

    /** Mettre à la corbeille (restaurer et supprimer : corbeille du noyau, gestionnaires). */
    public const CORBEILLE = 'vestiaire_enfants.corbeille';

    /** Ajouter, modifier, archiver ou mettre à la corbeille les enfants de son foyer (phase 56). */
    public const ENFANTS = 'vestiaire_enfants.enfants';

    /** Demander des vêtements (si le compte est un foyer). */
    public const DEMANDER = 'vestiaire_enfants.demander';

    /** Valider tout retour, répondre à toute demande ou l'annuler, voir toutes les demandes. */
    public const SUPERVISER = 'vestiaire_enfants.superviser';

    /** Foyers, listes, et tous les enfants (pas seulement ceux de son foyer). */
    public const GERER = 'vestiaire_enfants.gerer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        $libelles = [];
        foreach ([self::CONSULTER, self::CREER, self::MODIFIER, self::PRETER, self::PERTE, self::ARCHIVER, self::CORBEILLE, self::ENFANTS, self::DEMANDER, self::SUPERVISER, self::GERER] as $p) {
            $libelles[$p] = 'vestiaire_enfants.permissions.'.substr($p, \strlen('vestiaire_enfants.'));
        }

        return $libelles;
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Lecteur->value => [self::CONSULTER],
            Role::Contributeur->value => [self::CREER, self::MODIFIER, self::PRETER, self::PERTE, self::ARCHIVER, self::CORBEILLE, self::ENFANTS, self::DEMANDER],
            Role::Gestionnaire->value => [self::SUPERVISER, self::GERER],
        ];
    }
}
