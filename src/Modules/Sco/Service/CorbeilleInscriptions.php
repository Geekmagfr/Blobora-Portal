<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Corbeille\CorbeilleInterface;
use Blobora\Core\Domain\Corbeille\ElementCorbeille;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Infrastructure\PhotoClasseDepot;
use Blobora\Modules\Sco\Infrastructure\SortieDepot;

/**
 * Inscriptions dans la corbeille du noyau. La restauration est refusée si l'enfant a
 * entre-temps une autre inscription la même année ; la suppression définitive retire
 * créneaux, devoirs, fournitures et signalements ; le journal reste.
 */
final class CorbeilleInscriptions implements CorbeilleInterface
{
    public function __construct(
        private readonly InscriptionDepot $inscriptions,
        private readonly SortieDepot $sorties,
        private readonly GestionSouvenirs $souvenirs,
        private readonly PhotoClasseDepot $photosClasse,
        private readonly GestionPhotosClasse $gestionPhotosClasse,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionInscriptions::TYPE;
    }

    public function libelle(): string
    {
        return 'sco.corbeille.libelle';
    }

    public function elements(): array
    {
        return array_map(static fn (array $i): ElementCorbeille => new ElementCorbeille(GestionInscriptions::TYPE, (int) $i['id'], (string) $i['code'],
            trim($i['niveau'].' '.($i['classe'] ?? '')).' — '.$i['annee'], new \DateTimeImmutable((string) $i['supprime_le'], new \DateTimeZone('UTC')), null),
            $this->inscriptions->dansLaCorbeille());
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM sco_inscriptions WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $i = $this->trouver($id);
            if ($this->inscriptions->existe((int) $i['enfant_id'], (int) $i['annee_id'])) {
                throw new OperationRefusee('sco.corbeille.erreurs.deja_inscrit');
            }
            $this->inscriptions->definirCorbeille($id, false);
            $this->journal->ecrire($auteur, GestionInscriptions::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => (string) $i['code']]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $uuids = $this->connexion->transaction(function () use ($id, $auteur): array {
            $i = $this->trouver($id);
            // Les sorties partent en cascade avec l'inscription : leurs photos (table du noyau) sont détachées avant.
            $uuids = $this->souvenirs->detacherPhotos($this->sorties->idsDesInscriptions([$id]));
            // Photos de classe que cette seule inscription porte : elles partent avec elle (image, repères, noms des camarades).
            // Celles portées aussi par un frère ou une sœur restent.
            $seules = $this->photosClasse->seulementDe($id);
            array_push($uuids, ...$this->gestionPhotosClasse->detacherImages($seules));
            foreach ($seules as $photo) {
                $this->photosClasse->supprimer($photo);
            }
            $this->inscriptions->supprimer($id);
            $this->journal->ecrire($auteur, GestionInscriptions::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => (string) $i['code']]
                + (null === $auteur ? ['contexte' => ['purge_automatique' => true]] : []));

            return $uuids;
        });
        $this->souvenirs->effacerOrphelins($uuids);
    }

    /** @return array<string, mixed> */
    private function trouver(int $id): array
    {
        $i = $this->inscriptions->parId($id);

        return null !== $i && null !== $i['supprime_le'] ? $i : throw new OperationRefusee('core.corbeille.erreurs.introuvable');
    }
}
