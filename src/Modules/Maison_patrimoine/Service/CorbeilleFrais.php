<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Corbeille\CorbeilleInterface;
use Blobora\Core\Domain\Corbeille\ElementCorbeille;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Infrastructure\FraisDepot;

/**
 * Frais fixes dans la corbeille du noyau (SPECIFICATION §8). La suppression définitive
 * retire les montants ; le journal reste. Aucun montant n'est montré dans la corbeille.
 */
final class CorbeilleFrais implements CorbeilleInterface
{
    public function __construct(
        private readonly FraisDepot $frais,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionFrais::TYPE;
    }

    public function libelle(): string
    {
        return 'maison_patrimoine.corbeille.frais';
    }

    public function elements(): array
    {
        return array_map(static fn (array $f): ElementCorbeille => new ElementCorbeille(GestionFrais::TYPE, (int) $f['id'], (string) $f['code'], (string) $f['libelle'],
            new \DateTimeImmutable((string) $f['supprime_le'], new \DateTimeZone('UTC')), (string) $f['categorie']), $this->frais->dansLaCorbeille());
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_frais WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $f = $this->trouver($id);
            $this->frais->definirCorbeille($id, false);
            $this->journal->ecrire($auteur, GestionFrais::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => (string) $f['code']]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $f = $this->trouver($id);
            $this->frais->supprimer($id);
            $this->journal->ecrire($auteur, GestionFrais::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => (string) $f['code']]
                + (null === $auteur ? ['contexte' => ['purge_automatique' => true]] : []));
        });
    }

    /** @return array<string, mixed> */
    private function trouver(int $id): array
    {
        $f = $this->frais->parId($id, true, true);

        return null !== $f && null !== $f['supprime_le'] ? $f : throw new OperationRefusee('core.corbeille.erreurs.introuvable');
    }
}
