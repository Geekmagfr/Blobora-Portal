<?php

declare(strict_types=1);

namespace Blobora\Core\Service\Identite;

use Blobora\Core\Domain\Identite\ReglesGroupe;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Identite\GroupeDepot;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Kernel\Traducteur;

/**
 * Groupes d'un compte tels que transmis aux applications connectées
 * (revendication « groups », SPECIFICATION.md §17.2) : un groupe par rôle
 * inclus (un gestionnaire est aussi « Bénévoles » et « Lecteurs ») et ses
 * groupes libres actifs ; chacun {gid stable, displayName préfixé}.
 */
final class GroupesTransmis
{
    public const PARAMETRE_PREFIXE = 'identite.prefixe_groupes';

    public function __construct(
        private readonly GroupeDepot $groupes,
        private readonly ParametreDepot $parametres,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function prefixe(): string
    {
        $prefixe = $this->parametres->lire(self::PARAMETRE_PREFIXE);

        return \is_string($prefixe) && '' !== trim($prefixe) ? $prefixe : $this->prefixeParDefaut();
    }

    public function prefixeParDefaut(): string
    {
        $nom = $this->parametres->lire('portail.nom', '');

        return ReglesGroupe::prefixeParDefaut(\is_string($nom) ? $nom : '');
    }

    public function nomDuRole(Role $role): string
    {
        return $this->traducteur->t('core.groupes.roles.'.$role->value);
    }

    /** @return list<array{gid: string, displayName: string}> */
    public function pour(Utilisateur $compte): array
    {
        if (!$compte->actif || $compte->estAnonymise()) {
            return [];
        }
        $prefixe = $this->prefixe();
        $groupes = [];
        foreach ($compte->role->rolesInclus() as $role) {
            $groupes[] = ['gid' => 'role-'.$role->value, 'displayName' => $prefixe.$this->nomDuRole($role)];
        }
        foreach ($this->groupes->groupesActifsDe($compte->id) as $groupe) {
            $groupes[] = ['gid' => 'groupe-'.$groupe['id'], 'displayName' => $prefixe.$groupe['nom']];
        }

        return $groupes;
    }
}
