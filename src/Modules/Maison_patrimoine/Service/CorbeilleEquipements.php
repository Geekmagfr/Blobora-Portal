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
use Blobora\Modules\Maison_patrimoine\Domain\Rattachement;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EquipementDepot;

/**
 * Équipements dans la corbeille du noyau (SPECIFICATION §6). La suppression définitive
 * retire garanties, entretiens, interventions et photos ; le journal reste.
 */
final class CorbeilleEquipements implements CorbeilleInterface
{
    public function __construct(
        private readonly EquipementDepot $equipements,
        private readonly GestionInterventions $interventions,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionEquipements::TYPE;
    }

    public function libelle(): string
    {
        return 'maison_patrimoine.corbeille.equipements';
    }

    public function elements(): array
    {
        return array_map(static fn (array $e): ElementCorbeille => new ElementCorbeille(GestionEquipements::TYPE, (int) $e['id'], (string) $e['code'], (string) $e['nom'],
            new \DateTimeImmutable((string) $e['supprime_le'], new \DateTimeZone('UTC')), null === $e['piece'] ? null : (string) $e['piece']), $this->equipements->dansLaCorbeille());
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_equipements WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $e = $this->trouver($id);
            $this->equipements->definirCorbeille($id, false);
            $this->journal->ecrire($auteur, GestionEquipements::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => (string) $e['code']]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $fichiers = $this->connexion->transaction(function () use ($id, $auteur): array {
            $e = $this->trouver($id);
            $fichiers = $this->interventions->detacherPhotos(Rattachement::equipement($e));
            $this->equipements->supprimer($id);
            $this->journal->ecrire($auteur, GestionEquipements::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => (string) $e['code'],
                'contexte' => ['photos' => \count($fichiers)] + (null === $auteur ? ['purge_automatique' => true] : [])]);

            return $fichiers;
        });
        $this->photos->effacerOrphelins($fichiers);
    }

    /** @return array<string, mixed> */
    private function trouver(int $id): array
    {
        $e = $this->equipements->parId($id, true, true);

        return null !== $e && null !== $e['supprime_le'] ? $e : throw new OperationRefusee('core.corbeille.erreurs.introuvable');
    }
}
