<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Corbeille\CorbeilleInterface;
use Blobora\Core\Domain\Corbeille\ElementCorbeille;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Sco\Infrastructure\SortieDepot;

/** Corbeille des sorties scolaires : restauration et suppression définitive journalisées ; la suppression définitive retire les photos du souvenir. */
final class CorbeilleSorties implements CorbeilleInterface
{
    public function __construct(
        private readonly SortieDepot $sorties,
        private readonly GestionSouvenirs $souvenirs,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionSorties::TYPE;
    }

    public function libelle(): string
    {
        return 'sco.corbeille.sorties';
    }

    public function elements(): array
    {
        return array_map(static fn (array $l): ElementCorbeille => new ElementCorbeille(GestionSorties::TYPE, (int) $l['id'], (string) $l['code'], $l['jour'].' — '.$l['titre'],
            new \DateTimeImmutable((string) $l['supprime_le'], new \DateTimeZone('UTC')), null), $this->sorties->dansLaCorbeille());
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        return $this->sorties->expires($avant);
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $l = $this->trouver($id);
            $this->sorties->definirCorbeille($id, false);
            $this->journal->ecrire($auteur, GestionSorties::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => (string) $l['code']]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $uuids = $this->connexion->transaction(function () use ($id, $auteur): array {
            $l = $this->trouver($id);
            $uuids = $this->souvenirs->detacherPhotos([$id]);
            $this->sorties->supprimer($id);
            $this->journal->ecrire($auteur, GestionSorties::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => (string) $l['code']]
                + (null === $auteur ? ['contexte' => ['purge_automatique' => true]] : []));

            return $uuids;
        });
        $this->souvenirs->effacerOrphelins($uuids);
    }

    /** @return array<string, mixed> */
    private function trouver(int $id): array
    {
        $l = $this->sorties->parId($id);

        return null !== $l && null !== $l['supprime_le'] ? $l : throw new OperationRefusee('core.corbeille.erreurs.introuvable');
    }
}
