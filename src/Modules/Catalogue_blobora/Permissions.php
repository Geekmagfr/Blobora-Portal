<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora;

/**
 * Permissions de la Gestion du catalogue (catalogue-blobora.md §4.1) : réservées au rôle
 * Administrateur, qui détient toutes les permissions ; aucun autre rôle n'en reçoit.
 */
final class Permissions
{
    /** Tableau de bord, opérations. */
    public const CONSULTER = 'catalogue_blobora.consulter';

    /** Publier une version, renouveler le catalogue. */
    public const PUBLIER = 'catalogue_blobora.publier';

    /** Clés et accès de publication (Paramètres du module). */
    public const CLES = 'catalogue_blobora.cles';

    /** @return array<string, string> */
    public static function toutes(): array
    {
        return [
            self::CONSULTER => 'catalogue_blobora.permissions.consulter',
            self::PUBLIER => 'catalogue_blobora.permissions.publier',
            self::CLES => 'catalogue_blobora.permissions.cles',
        ];
    }

    /** @return array<string, list<string>> */
    public static function matrice(): array
    {
        return [];
    }
}
