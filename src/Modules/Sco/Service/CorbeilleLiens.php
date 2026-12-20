<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Corbeille\CorbeilleInterface;
use Blobora\Core\Domain\Corbeille\ElementCorbeille;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Sco\Infrastructure\LienDepot;

/** Corbeille des liens scolaires : restauration et suppression définitive journalisées. */
final class CorbeilleLiens implements CorbeilleInterface
{
    public function __construct(
        private readonly LienDepot $liens,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionLiens::TYPE;
    }

    public function libelle(): string
    {
        return 'sco.corbeille.liens';
    }

    public function elements(): array
    {
        return array_map(static fn (array $l): ElementCorbeille => new ElementCorbeille(GestionLiens::TYPE, (int) $l['id'], (string) $l['code'], (string) $l['titre'],
            new \DateTimeImmutable((string) $l['supprime_le'], new \DateTimeZone('UTC')), null), $this->liens->dansLaCorbeille());
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        return $this->liens->expires($avant);
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $l = $this->trouver($id);
            $this->liens->definirCorbeille($id, false);
            $this->journal->ecrire($auteur, GestionLiens::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => (string) $l['code']]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $l = $this->trouver($id);
            $this->liens->supprimer($id);
            $this->journal->ecrire($auteur, GestionLiens::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => (string) $l['code']]
                + (null === $auteur ? ['contexte' => ['purge_automatique' => true]] : []));
        });
    }

    /** @return array<string, mixed> */
    private function trouver(int $id): array
    {
        $l = $this->liens->parId($id);

        return null !== $l && null !== $l['supprime_le'] ? $l : throw new OperationRefusee('core.corbeille.erreurs.introuvable');
    }
}
