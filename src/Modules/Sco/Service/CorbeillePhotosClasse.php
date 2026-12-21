<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Corbeille\CorbeilleInterface;
use Blobora\Core\Domain\Corbeille\ElementCorbeille;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Sco\Infrastructure\PhotoClasseDepot;

/** Corbeille des photos de classe : restauration et suppression définitive journalisées ; la suppression définitive efface l'image, les repères et les noms des camarades. */
final class CorbeillePhotosClasse implements CorbeilleInterface
{
    public function __construct(
        private readonly PhotoClasseDepot $photos,
        private readonly GestionPhotosClasse $gestion,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionPhotosClasse::TYPE;
    }

    public function libelle(): string
    {
        return 'sco.corbeille.photos_classe';
    }

    public function elements(): array
    {
        return array_map(static fn (array $l): ElementCorbeille => new ElementCorbeille(GestionPhotosClasse::TYPE, (int) $l['id'], (string) $l['code'], (string) $l['titre'],
            new \DateTimeImmutable((string) $l['supprime_le'], new \DateTimeZone('UTC')), null), $this->photos->dansLaCorbeille());
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        return $this->photos->expires($avant);
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $l = $this->trouver($id);
            $this->photos->definirCorbeille($id, false);
            $this->journal->ecrire($auteur, GestionPhotosClasse::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => (string) $l['code']]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $uuids = $this->connexion->transaction(function () use ($id, $auteur): array {
            $l = $this->trouver($id);
            $uuids = $this->gestion->detacherImages([$id]);
            $this->photos->supprimer($id);
            $this->journal->ecrire($auteur, GestionPhotosClasse::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => (string) $l['code']]
                + (null === $auteur ? ['contexte' => ['purge_automatique' => true]] : []));

            return $uuids;
        });
        $this->gestion->effacerOrphelins($uuids);
    }

    /** @return array<string, mixed> */
    private function trouver(int $id): array
    {
        $l = $this->photos->parId($id);

        return null !== $l && null !== $l['supprime_le'] ? $l : throw new OperationRefusee('core.corbeille.erreurs.introuvable');
    }
}
