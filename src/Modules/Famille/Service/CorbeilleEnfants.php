<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Service;

use Blobora\Core\Domain\Corbeille\CorbeilleInterface;
use Blobora\Core\Domain\Corbeille\ElementCorbeille;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\EvenementsDiffuses;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Famille\Domain\Visibilite;
use Blobora\Modules\Famille\Infrastructure\EnfantDepot;
use Blobora\Modules\Famille\Module;

/**
 * Enfants dans la corbeille du noyau (modules/famille/SPECIFICATION.md §4.3) :
 * restauration ; suppression définitive de la fiche, de sa photo, de ses
 * rattachements et du lien de compte, puis diffusion de `famille.enfant.supprime`.
 * Le journal garde la trace (identifiant seul).
 */
final class CorbeilleEnfants implements CorbeilleInterface
{
    public function __construct(
        private readonly EnfantDepot $enfants,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly PhotoService $photos,
        private readonly EvenementsDiffuses $evenements,
        private readonly LiensEnfants $liens,
    ) {
    }

    public function type(): string
    {
        return GestionEnfants::TYPE;
    }

    public function libelle(): string
    {
        return 'famille.corbeille.libelle';
    }

    public function elements(): array
    {
        $elements = [];
        foreach ($this->enfants->tous(true) as $e) {
            // Le prénom sert de repère aux gestionnaires (un enfant n'a pas de code public).
            $elements[] = new ElementCorbeille(GestionEnfants::TYPE, $e['id'], Visibilite::code($e['id']), $e['prenom'],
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
            $this->journal->ecrire($auteur, GestionEnfants::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => Visibilite::code($id)]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $fichiers = $this->connexion->transaction(function () use ($id, $auteur): array {
            $e = $this->enfants->parId($id, true) ?? throw new OperationRefusee('core.corbeille.erreurs.introuvable');
            // Garde-fou : un module a pu se mettre à l'utiliser depuis la mise à la corbeille.
            if ([] !== $this->liens->utilisations($id)) {
                throw new OperationRefusee('famille.enfants.erreurs.utilise', ['prenom' => $e['prenom']]);
            }
            $fichiers = $this->photos->detacherTout(GestionEnfants::TYPE, $id);
            $this->enfants->supprimer($id);
            $this->journal->ecrire($auteur, GestionEnfants::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => Visibilite::code($id),
                'contexte' => ['photos' => \count($fichiers), 'rattachements' => \count($e['rattaches'])] + (null === $auteur ? ['purge_automatique' => true] : [])]);
            $this->evenements->emettre(Module::EVENEMENT_SUPPRIME, GestionEnfants::donneesEvenement($id), $e['is_demo']);

            return $fichiers;
        });
        $this->photos->effacerOrphelins($fichiers);
    }
}
