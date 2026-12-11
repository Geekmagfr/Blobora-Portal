<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Enfant;

use Blobora\Core\Domain\Securite\Utilisateur;

/**
 * Référentiel commun des enfants (docs/specifications/referentiel-enfants.md,
 * ADR 0056) : contrat du noyau en lecture seule. L'implémentation neutre
 * (AucunReferentielEnfants) n'a aucun enfant ; un module (Famille) la remplace
 * dans services(). Le nom « enfant » ne figure que dans ce contrat, jamais dans
 * un écran du noyau (même compromis que AdhesionsInterface).
 *
 * Visibilité (§3.3), appliquée à chaque lecture : un compte qui gère le
 * référentiel voit tous les enfants ; sinon, ceux auxquels il est rattaché et
 * celui dont il est le compte personnel. Un enfant non visible est « absent ».
 */
interface EnfantsInterface
{
    /** Un module fournit-il le référentiel ? */
    public function disponible(): bool;

    /**
     * Enfants visibles de ce compte, triés par ordre puis prénom ; actifs seulement
     * par défaut. Jamais ceux de la corbeille.
     *
     * @return list<Enfant>
     */
    public function visibles(Utilisateur $compte, bool $archives = false): array;

    /** Un enfant visible de ce compte (actif ou archivé), sinon null : inexistant, à la corbeille ou non visible. */
    public function enfant(Utilisateur $compte, int $id): ?Enfant;

    public function peutVoir(Utilisateur $compte, int $id): bool;

    public function estRattache(int $id, int $utilisateurId): bool;

    /** Enfant dont ce compte est le compte personnel, ou null. */
    public function enfantDuCompte(int $utilisateurId): ?int;

    /** Page où l'on gère les enfants, ou null sans référentiel. */
    public function adresseGestion(): ?string;
}
