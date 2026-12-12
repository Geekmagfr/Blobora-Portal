<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Service;

use Blobora\Core\Domain\Corbeille\CorbeilleInterface;
use Blobora\Core\Domain\Corbeille\ElementCorbeille;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;

/**
 * Jouets dans la corbeille du noyau (SPECIFICATION §4.2.7) : la restauration retrouve
 * la fiche ; la suppression définitive retire médias, proches, prêts et mouvements
 * (les fichiers ne sont effacés que s'ils ne sont plus référencés ; le journal garde tout).
 */
final class CorbeilleJouets implements CorbeilleInterface
{
    public function __construct(
        private readonly JouetDepot $jouets,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionJouets::TYPE;
    }

    public function libelle(): string
    {
        return 'coffre_jouets.corbeille.libelle';
    }

    public function elements(): array
    {
        $elements = [];
        foreach ($this->connexion->pdo()->query(JouetDepot::SELECT.' WHERE j.supprime_le IS NOT NULL ORDER BY j.supprime_le DESC')->fetchAll(\PDO::FETCH_ASSOC) as $j) {
            $elements[] = new ElementCorbeille(GestionJouets::TYPE, (int) $j['id'], (string) $j['code'], (string) $j['nom'],
                new \DateTimeImmutable((string) $j['supprime_le'], new \DateTimeZone('UTC')), (string) $j['coffre_nom']);
        }

        return $elements;
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM coffre_jouets_jouets WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $j = $this->dansLaCorbeille($id);
            $this->jouets->mettreAJour($id, ['supprime_le' => null]);
            $this->journal->ecrire($auteur, GestionJouets::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => (string) $j['code']]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $fichiers = $this->connexion->transaction(function () use ($id, $auteur): array {
            $j = $this->dansLaCorbeille($id);
            $fichiers = [];
            foreach (GestionJouets::NATURES as $type) {
                $fichiers = array_merge($fichiers, $this->photos->detacherTout($type, $id));
            }
            $pdo = $this->connexion->pdo();
            $compter = static function (string $sql) use ($pdo, $id): int {
                $requete = $pdo->prepare($sql);
                $requete->execute(['id' => $id]);

                return $requete->rowCount();
            };
            $prets = $compter('DELETE FROM coffre_jouets_prets WHERE jouet_id = :id');
            $mouvements = $compter('DELETE FROM coffre_jouets_mouvements WHERE jouet_id = :id');
            $proches = $compter('DELETE FROM coffre_jouets_proches WHERE jouet_id = :id');
            $compter('DELETE FROM coffre_jouets_jouets WHERE id = :id AND supprime_le IS NOT NULL');
            $this->journal->ecrire($auteur, GestionJouets::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => (string) $j['code'],
                'contexte' => ['medias' => \count($fichiers), 'prets' => $prets, 'mouvements' => $mouvements, 'proches' => $proches] + (null === $auteur ? ['purge_automatique' => true] : [])]);

            return $fichiers;
        });
        $this->photos->effacerOrphelins($fichiers);
    }

    /** @return array<string, mixed> */
    private function dansLaCorbeille(int $id): array
    {
        $j = $this->jouets->parId($id, true, true);
        if (null === $j || null === $j['supprime_le']) {
            throw new OperationRefusee('core.corbeille.erreurs.introuvable');
        }

        return $j;
    }
}
