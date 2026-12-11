<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Service;

use Blobora\Core\Domain\Securite\AnonymisationCompteInterface;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Modules\Famille\Domain\Visibilite;
use Blobora\Modules\Famille\Infrastructure\EnfantDepot;

/**
 * Un compte anonymisé perd ses rattachements et son lien de compte d'enfant
 * (modules/famille/SPECIFICATION.md §4.4), dans la transaction de l'anonymisation.
 */
final class AnonymisationFamille implements AnonymisationCompteInterface
{
    public function __construct(private readonly EnfantDepot $enfants, private readonly JournalWriter $journal)
    {
    }

    public function anonymiser(int $utilisateurId, Utilisateur $auteur): void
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
}
