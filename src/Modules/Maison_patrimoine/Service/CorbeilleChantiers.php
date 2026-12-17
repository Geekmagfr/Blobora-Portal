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
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;

/**
 * Chantiers dans la corbeille du noyau (SPECIFICATION §4.2.3). La suppression définitive
 * retire jalons, lignes, photos, comparaisons et interventions ; le journal et les équipements restent.
 */
final class CorbeilleChantiers implements CorbeilleInterface
{
    public function __construct(
        private readonly ChantierDepot $chantiers,
        private readonly GestionInterventions $interventions,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionChantiers::TYPE;
    }

    public function libelle(): string
    {
        return 'maison_patrimoine.corbeille.libelle';
    }

    public function elements(): array
    {
        return array_map(static fn (array $c): ElementCorbeille => new ElementCorbeille(GestionChantiers::TYPE, (int) $c['id'], (string) $c['code'], (string) $c['titre'],
            new \DateTimeImmutable((string) $c['supprime_le'], new \DateTimeZone('UTC')), null === $c['type'] ? null : (string) $c['type']), $this->chantiers->dansLaCorbeille());
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_chantiers WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $c = $this->trouver($id);
            $this->chantiers->definirCorbeille($id, false);
            $this->journal->ecrire($auteur, GestionChantiers::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => (string) $c['code']]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $fichiers = $this->connexion->transaction(function () use ($id, $auteur): array {
            $c = $this->trouver($id);
            $fichiers = [...$this->photos->detacherTout(GestionChantiers::TYPE, $id), ...$this->interventions->detacherPhotos(Rattachement::chantier($c))];
            $this->chantiers->supprimer($id);
            $this->journal->ecrire($auteur, GestionChantiers::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => (string) $c['code'],
                'contexte' => ['photos' => \count($fichiers)] + (null === $auteur ? ['purge_automatique' => true] : [])]);

            return $fichiers;
        });
        $this->photos->effacerOrphelins($fichiers);
    }

    /** @return array<string, mixed> */
    private function trouver(int $id): array
    {
        $c = $this->chantiers->parId($id, true, true);

        return null !== $c && null !== $c['supprime_le'] ? $c : throw new OperationRefusee('core.corbeille.erreurs.introuvable');
    }
}
