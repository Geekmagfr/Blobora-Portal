<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Corbeille\CorbeilleInterface;
use Blobora\Core\Domain\Corbeille\ElementCorbeille;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Maison_patrimoine\Infrastructure\SinistreDepot;

/**
 * Sinistres dans la corbeille du noyau (SPECIFICATION §7). La suppression définitive retire les
 * montants et les photos ; le journal reste. Aucun montant n'est montré dans la corbeille.
 */
final class CorbeilleSinistres implements CorbeilleInterface
{
    public function __construct(
        private readonly SinistreDepot $sinistres,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionSinistres::TYPE;
    }

    public function libelle(): string
    {
        return 'maison_patrimoine.corbeille.sinistres';
    }

    public function elements(): array
    {
        return array_map(static fn (array $x): ElementCorbeille => new ElementCorbeille(GestionSinistres::TYPE, (int) $x['id'], (string) $x['code'],
            mb_strimwidth((string) $x['circonstances'], 0, 80, '…'), new \DateTimeImmutable((string) $x['supprime_le'], new \DateTimeZone('UTC')), null), $this->sinistres->dansLaCorbeille());
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_sinistres WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $x = $this->trouver($id);
            $this->sinistres->definirCorbeille($id, false);
            $this->journal->ecrire($auteur, GestionSinistres::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => (string) $x['code']]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $fichiers = $this->connexion->transaction(function () use ($id, $auteur): array {
            $x = $this->trouver($id);
            $fichiers = [];
            foreach (GestionSinistres::PHOTOS as $type) {
                $fichiers = [...$fichiers, ...$this->photos->detacherTout($type, $id)];
            }
            $this->sinistres->supprimer($id);
            $this->journal->ecrire($auteur, GestionSinistres::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => (string) $x['code'],
                'contexte' => ['photos' => \count($fichiers)] + (null === $auteur ? ['purge_automatique' => true] : [])]);

            return $fichiers;
        });
        $this->photos->effacerOrphelins($fichiers);
    }

    /** @return array<string, mixed> */
    private function trouver(int $id): array
    {
        $x = $this->sinistres->parId($id, true, true);

        return null !== $x && null !== $x['supprime_le'] ? $x : throw new OperationRefusee('core.corbeille.erreurs.introuvable');
    }
}
