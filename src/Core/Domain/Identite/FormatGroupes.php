<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Identite;

/**
 * Forme de la revendication « groups » transmise à une application connectée
 * (ADR 0049). Le noyau seul fabrique les jetons : un profil d'application ne
 * peut que choisir l'un de ces formats.
 */
enum FormatGroupes: string
{
    /** [{"gid": "role-contributeur", "displayName": "LET — Contributeur"}, …] : Nextcloud (user_oidc), comportement historique. */
    case Objets = 'objets';

    /** ["LET — Contributeur", …] : BookStack et la plupart des applications. */
    case Noms = 'noms';

    /**
     * @param list<array{gid: string, displayName: string}> $groupes
     *
     * @return list<array{gid: string, displayName: string}>|list<string>
     */
    public function transformer(array $groupes): array
    {
        return match ($this) {
            self::Objets => $groupes,
            self::Noms => array_values(array_map(static fn (array $g): string => $g['displayName'], $groupes)),
        };
    }
}
