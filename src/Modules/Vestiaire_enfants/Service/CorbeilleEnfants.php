<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Corbeille\CorbeilleInterface;
use Blobora\Core\Domain\Corbeille\ElementCorbeille;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\EnfantDepot;

/**
 * Enfants dans la corbeille du noyau (phase 56) : seul un enfant sans vêtement
 * y entre. La restauration le rend à ses foyers ; la suppression définitive
 * retire la fiche et ses liens aux foyers (le journal garde la trace, sans prénom).
 */
final class CorbeilleEnfants implements CorbeilleInterface
{
    public function __construct(
        private readonly EnfantDepot $enfants,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionEnfants::TYPE;
    }

    public function libelle(): string
    {
        return 'vestiaire_enfants.corbeille.libelle_enfants';
    }

    public function elements(): array
    {
        $elements = [];
        foreach ($this->enfants->tous(true) as $e) {
            // Le prénom sert de repère (et de confirmation) : un enfant n'a pas de code public.
            $elements[] = new ElementCorbeille(GestionEnfants::TYPE, $e['id'], $e['prenom'], '',
                new \DateTimeImmutable((string) $e['supprime_le'], new \DateTimeZone('UTC')));
        }
        usort($elements, static fn (ElementCorbeille $a, ElementCorbeille $b): int => $b->supprimeLe <=> $a->supprimeLe);

        return $elements;
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        return $this->enfants->expirees($avant);
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $this->enfants->parId($id, true) ?? throw new OperationRefusee('core.corbeille.erreurs.introuvable');
            $this->enfants->restaurer($id);
            $this->journal->ecrire($auteur, GestionEnfants::TYPE, 'restauration', ['entite_id' => $id]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $this->enfants->parId($id, true) ?? throw new OperationRefusee('core.corbeille.erreurs.introuvable');
            // Garde-fou : aucun vêtement n'a pu lui être rattaché depuis (il n'est plus proposé).
            if ($this->enfants->nombreVetements($id) > 0) {
                throw new OperationRefusee('vestiaire_enfants.enfants.erreurs.vetements_corbeille');
            }
            $this->enfants->supprimer($id);
            $this->journal->ecrire($auteur, GestionEnfants::TYPE, 'suppression_definitive', ['entite_id' => $id]
                + (null === $auteur ? ['contexte' => ['purge_automatique' => true]] : []));
        });
    }
}
