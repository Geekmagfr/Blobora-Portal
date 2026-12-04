<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Corbeille\CorbeilleInterface;
use Blobora\Core\Domain\Corbeille\ElementCorbeille;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;

/**
 * Vêtements dans la corbeille du noyau (SPECIFICATION §4.2) : la restauration
 * retrouve statut, regroupements, historique et photo ; la suppression définitive
 * retire prêts, mouvements, appartenances, vêtements demandés et photo (le
 * journal garde la trace).
 */
final class CorbeilleVetements implements CorbeilleInterface
{
    public function __construct(
        private readonly VetementDepot $vetements,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionVetements::TYPE;
    }

    public function libelle(): string
    {
        return 'vestiaire_enfants.corbeille.libelle';
    }

    public function elements(): array
    {
        $elements = [];
        foreach ($this->connexion->pdo()->query(VetementDepot::SELECT.' WHERE v.supprime_le IS NOT NULL ORDER BY v.supprime_le DESC')->fetchAll() as $v) {
            $elements[] = new ElementCorbeille(GestionVetements::TYPE, (int) $v['id'], (string) $v['code'], VetementDepot::titre($v),
                new \DateTimeImmutable((string) $v['supprime_le'], new \DateTimeZone('UTC')), (string) $v['enfant_prenom']);
        }

        return $elements;
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM vestiaire_enfants_vetements WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $v = $this->dansLaCorbeille($id);
            $this->vetements->mettreAJour($id, ['supprime_le' => null]);
            $this->journal->ecrire($auteur, GestionVetements::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => (string) $v['code']]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $fichiers = $this->connexion->transaction(function () use ($id, $auteur): array {
            $v = $this->dansLaCorbeille($id);
            $pdo = $this->connexion->pdo();
            $fichiers = $this->photos->detacherTout(GestionVetements::TYPE, $id);
            $compter = static function (string $sql) use ($pdo, $id): int {
                $requete = $pdo->prepare($sql);
                $requete->execute(['id' => $id]);

                return $requete->rowCount();
            };
            $prets = $compter('DELETE FROM vestiaire_enfants_prets WHERE vetement_id = :id');
            $mouvements = $compter('DELETE FROM vestiaire_enfants_mouvements WHERE vetement_id = :id');
            $compter('DELETE FROM vestiaire_enfants_regroupements_vetements WHERE vetement_id = :id');
            $compter('DELETE FROM vestiaire_enfants_demandes_vetements WHERE vetement_id = :id');
            // Une demande qui ne porte plus sur aucun vêtement disparaît avec lui.
            $pdo->exec('DELETE d FROM vestiaire_enfants_demandes d WHERE NOT EXISTS (SELECT 1 FROM vestiaire_enfants_demandes_vetements x WHERE x.demande_id = d.id)');
            $compter('DELETE FROM vestiaire_enfants_vetements WHERE id = :id AND supprime_le IS NOT NULL');
            $this->journal->ecrire($auteur, GestionVetements::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => (string) $v['code'],
                'contexte' => ['photos' => \count($fichiers), 'prets' => $prets, 'mouvements' => $mouvements] + (null === $auteur ? ['purge_automatique' => true] : [])]);

            return $fichiers;
        });
        $this->photos->effacerOrphelins($fichiers);
    }

    /** @return array<string, mixed> */
    private function dansLaCorbeille(int $id): array
    {
        $v = $this->vetements->parId($id, true, true);
        if (null === $v || null === $v['supprime_le']) {
            throw new OperationRefusee('core.corbeille.erreurs.introuvable');
        }

        return $v;
    }
}
