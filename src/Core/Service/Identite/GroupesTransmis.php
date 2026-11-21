<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Identite;

use PortailAsso\Core\Domain\Identite\ReglesGroupe;
use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Identite\GroupeDepot;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Kernel\Traducteur;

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
        $association = $this->parametres->lire('association.nom', '');

        return ReglesGroupe::prefixeParDefaut(\is_string($association) ? $association : '');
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
