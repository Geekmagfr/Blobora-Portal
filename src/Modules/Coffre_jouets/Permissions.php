<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets;

use Blobora\Core\Domain\Securite\Role;

/** Permissions du module Coffre à jouets (modules/coffre_jouets/SPECIFICATION.md §5). */
final class Permissions
{
    /** Coffres, jouets, recherche, filtres — sans aucun montant. */
    public const CONSULTER = 'coffre_jouets.consulter';

    /** Voir prix, valeurs, écarts, parts, filtres de prix, tableau de bord et comparateur. */
    public const MONTANTS = 'coffre_jouets.montants';

    public const CREER = 'coffre_jouets.creer';

    /** Compléter une fiche, gérer médias et notices, proposer au public. */
    public const MODIFIER = 'coffre_jouets.modifier';

    public const TRANSFERER = 'coffre_jouets.transferer';

    /** Prêter, enregistrer un retour, prolonger ; voir les emprunteurs. */
    public const PRETER = 'coffre_jouets.preter';

    /** Donner, vendre, archiver, annuler une sortie. */
    public const SORTIR = 'coffre_jouets.sortir';

    /** Mettre à la corbeille (restaurer et supprimer : corbeille du noyau). */
    public const CORBEILLE = 'coffre_jouets.corbeille';

    public const EXPORTER = 'coffre_jouets.exporter';

    /** Coffres, réglages, consultation publique du module. */
    public const GERER = 'coffre_jouets.gerer';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        $libelles = [];
        foreach ([self::CONSULTER, self::MONTANTS, self::CREER, self::MODIFIER, self::TRANSFERER, self::PRETER, self::SORTIR, self::CORBEILLE, self::EXPORTER, self::GERER] as $p) {
            $libelles[$p] = 'coffre_jouets.permissions.'.substr($p, \strlen('coffre_jouets.'));
        }

        return $libelles;
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [
            Role::Lecteur->value => [self::CONSULTER],
            Role::Contributeur->value => [self::MONTANTS, self::CREER, self::MODIFIER, self::TRANSFERER, self::PRETER, self::SORTIR, self::CORBEILLE, self::EXPORTER],
            Role::Gestionnaire->value => [self::GERER],
        ];
    }
}
