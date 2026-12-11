<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Service;

use Blobora\Core\Domain\Securite\AnonymisationCompteInterface;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Modules\Famille\Domain\Visibilite;
use Blobora\Modules\Famille\Infrastructure\EnfantDepot;

/**
 * Un compte anonymisé perd ses rattachements et son lien de compte d'enfant
 * (modules/famille/SPECIFICATION.md §4.4), dans la transaction de l'anonymisation.
 * Si le module était désactivé à ce moment, rattraper() le fait ensuite (tâche
 * planifiée, et lectures du référentiel qui ignorent les comptes anonymisés).
 */
final class AnonymisationFamille implements AnonymisationCompteInterface
{
    public function __construct(
        private readonly EnfantDepot $enfants,
        private readonly JournalWriter $journal,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly Connexion $connexion,
    ) {
    }

    public function anonymiser(int $utilisateurId, ?Utilisateur $auteur): void
    {
        $retraits = $this->enfants->detacherCompte($utilisateurId);
        foreach ($retraits['rattachements'] as $id) {
            $this->journal->ecrire($auteur, GestionEnfants::TYPE, 'rattachements', ['entite_id' => $id, 'entite_code' => Visibilite::code($id),
                'contexte' => ['ajoutes' => [], 'retires' => [$utilisateurId], 'anonymisation' => true]]);
        }
        foreach ($retraits['compte_de'] as $id) {
            $this->journal->ecrire($auteur, GestionEnfants::TYPE, 'compte_enfant', ['entite_id' => $id, 'entite_code' => Visibilite::code($id),
                'contexte' => ['avant' => $utilisateurId, 'apres' => null, 'anonymisation' => true]]);
        }
    }

    /**
     * Retire les liens des comptes anonymisés pendant que le module était désactivé.
     *
     * @return int comptes concernés
     */
    public function rattraper(): int
    {
        $anonymises = array_values(array_filter($this->enfants->comptesLies(), fn (int $id): bool => $this->utilisateurs->parId($id)?->estAnonymise() ?? true));
        foreach ($anonymises as $id) {
            $this->connexion->transaction(fn () => $this->anonymiser($id, null));
        }

        return \count($anonymises);
    }
}
