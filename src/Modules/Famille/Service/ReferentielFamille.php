<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Service;

use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Famille\Domain\Visibilite;
use Blobora\Modules\Famille\Infrastructure\EnfantDepot;
use Blobora\Modules\Famille\Permissions;

/**
 * Le module Famille fournit le référentiel commun des enfants (EnfantsInterface,
 * ADR 0056) : il remplace l'implémentation neutre du noyau dans services().
 * Chaque lecture applique la règle de visibilité (Domain\Visibilite).
 *
 * @phpstan-import-type LigneEnfant from EnfantDepot
 */
final class ReferentielFamille implements EnfantsInterface
{
    public function __construct(
        private readonly EnfantDepot $enfants,
        private readonly Policy $policy,
        private readonly PhotoService $photos,
        private readonly UtilisateurDepot $utilisateurs,
    ) {
    }

    public function disponible(): bool
    {
        return true;
    }

    public function visibles(Utilisateur $compte, bool $archives = false): array
    {
        $lignes = array_values(array_filter($this->enfants->tous(), fn (array $e): bool => ($archives || $e['actif']) && $this->voit($compte, $e)));
        // Ordre du référentiel : ordre puis prénom, archivés compris (le dépôt place les actifs d'abord).
        usort($lignes, static fn (array $a, array $b): int => [$a['ordre'], mb_strtolower($a['prenom']), $a['id']] <=> [$b['ordre'], mb_strtolower($b['prenom']), $b['id']]);

        return $this->valeurs($lignes);
    }

    public function enfant(Utilisateur $compte, int $id): ?Enfant
    {
        $e = $this->enfants->parId($id);

        return null !== $e && $this->voit($compte, $e) ? $this->valeurs([$e])[0] : null;
    }

    public function peutVoir(Utilisateur $compte, int $id): bool
    {
        return null !== $this->enfant($compte, $id);
    }

    public function estRattache(int $id, int $utilisateurId): bool
    {
        return \in_array($utilisateurId, $this->enfants->parId($id)['rattaches'] ?? [], true) && !$this->anonymise($utilisateurId);
    }

    public function enfantDuCompte(int $utilisateurId): ?int
    {
        return $this->anonymise($utilisateurId) ? null : $this->enfants->parCompte($utilisateurId);
    }

    /** Un compte anonymisé n'a plus aucun lien, même si le module était désactivé lors de l'anonymisation (rattrapage planifié). */
    private function anonymise(int $utilisateurId): bool
    {
        return $this->utilisateurs->parId($utilisateurId)?->estAnonymise() ?? true;
    }

    public function adresseGestion(): string
    {
        return '/famille';
    }

    /** @param LigneEnfant $e */
    public function voit(Utilisateur $compte, array $e): bool
    {
        return Visibilite::peutVoir($e['rattaches'], $e['compte_id'], $compte->id, $this->policy->autorise($compte, Permissions::GERER), $compte->estAnonymise());
    }

    /** @param LigneEnfant $e */
    public function peutModifier(Utilisateur $compte, array $e): bool
    {
        return $this->policy->autorise($compte, Permissions::ENFANTS)
            && Visibilite::peutModifier($e['rattaches'], $compte->id, $this->policy->autorise($compte, Permissions::GERER));
    }

    /**
     * @param list<LigneEnfant> $lignes
     *
     * @return list<Enfant>
     */
    private function valeurs(array $lignes): array
    {
        $photos = $this->photos->principales(GestionEnfants::TYPE, array_map(static fn (array $e): int => $e['id'], $lignes));

        return array_map(static fn (array $e): Enfant => new Enfant(
            $e['id'],
            $e['prenom'],
            null === $e['date_naissance'] ? null : new \DateTimeImmutable($e['date_naissance']),
            $e['couleur'],
            $e['actif'],
            $e['is_demo'],
            isset($photos[$e['id']]) ? '/famille/enfants/'.$e['id'].'/miniature' : null,
            $e['rattaches'],
            $e['compte_id'],
        ), $lignes);
    }
}
