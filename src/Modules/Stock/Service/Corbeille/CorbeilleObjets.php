<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service\Corbeille;

use PortailAsso\Core\Domain\Corbeille\CorbeilleInterface;
use PortailAsso\Core\Domain\Corbeille\ElementCorbeille;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Core\Service\PhotoService;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Infrastructure\InterventionDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Service\Disponibilites;
use PortailAsso\Modules\Stock\Service\GestionObjets;

/**
 * Objets dans la corbeille (SPECIFICATION.md §19 ; décisions du 20/11/2026, phase 16).
 *
 * - Mise à la corbeille (bénévole) : refusée pendant un prêt ou une réservation
 *   et tant qu'une intervention est ouverte ; la fiche disparaît des listes et
 *   sa disponibilité devient « dans la corbeille ».
 * - Restauration (gestionnaire) : la fiche revient telle quelle, photos,
 *   historique, kits et lots compris.
 * - Suppression définitive (gestionnaire, ou purge automatique) : la fiche et
 *   tout ce qui en dépend sont supprimés — photos, lignes de prêt (un prêt sans
 *   autre ligne disparaît), interventions et leurs pièces, mouvements, place
 *   dans les kits et lots. Les quantités d'articles ne changent pas : les
 *   mouvements d'articles restent, détachés de l'objet. Le journal garde tout.
 */
final class CorbeilleObjets implements CorbeilleInterface
{
    public function __construct(
        private readonly ObjetDepot $objets,
        private readonly InterventionDepot $interventions,
        private readonly Disponibilites $disponibilites,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionObjets::TYPE;
    }

    public function libelle(): string
    {
        return 'stock.corbeille.objets';
    }

    /**
     * @param array<string, mixed> $saisie version
     *
     * @throws OperationRefusee prêt en cours, intervention ouverte, conflit de version
     */
    public function mettre(Objet $objet, array $saisie, Utilisateur $auteur): void
    {
        if ($objet->supprime) {
            return;
        }
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $this->connexion->transaction(function () use ($objet, $version, $auteur): void {
            $this->objets->verrouiller([$objet->id]);
            if (\in_array($this->disponibilites->calculer($objet), [Disponibilite::Prete, Disponibilite::Reserve], true)) {
                throw new OperationRefusee('stock.corbeille.erreurs.pret');
            }
            if ($this->interventions->nombreOuvertes($objet->id) > 0) {
                throw new OperationRefusee('stock.corbeille.erreurs.intervention');
            }
            $requete = $this->connexion->pdo()->prepare('UPDATE stock_objets SET supprime_le = UTC_TIMESTAMP(), version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
            $requete->execute(['id' => $objet->id, 'version' => $version]);
            if (1 !== $requete->rowCount()) {
                throw new OperationRefusee('stock.objets.erreurs.conflit');
            }
            $this->disponibilites->recalculer($objet->id);
            $this->journal->ecrire($auteur, GestionObjets::TYPE, 'corbeille', ['entite_id' => $objet->id, 'entite_code' => $objet->code, 'ancienne' => $objet->designation]);
        });
    }

    public function elements(): array
    {
        $requete = $this->connexion->pdo()->query('SELECT o.id, o.code, o.designation, o.supprime_le, c.libelle AS categorie FROM stock_objets o JOIN stock_categories c ON c.id = o.categorie_id '
            .'WHERE o.supprime_le IS NOT NULL ORDER BY o.supprime_le DESC, o.id DESC');

        return array_map(static fn (array $l): ElementCorbeille => new ElementCorbeille(GestionObjets::TYPE, (int) $l['id'], (string) $l['code'], (string) $l['designation'],
            new \DateTimeImmutable((string) $l['supprime_le'], new \DateTimeZone('UTC')), (string) $l['categorie']), $requete ? $requete->fetchAll(\PDO::FETCH_ASSOC) : []);
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM stock_objets WHERE supprime_le IS NOT NULL AND supprime_le < :avant ORDER BY id');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            $objet = $this->dansLaCorbeille($id);
            $this->connexion->pdo()->prepare('UPDATE stock_objets SET supprime_le = NULL, version = version + 1 WHERE id = :id')->execute(['id' => $id]);
            $this->disponibilites->recalculer($id);
            $this->journal->ecrire($auteur, GestionObjets::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => $objet->code, 'nouvelle' => $objet->designation]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $fichiers = $this->connexion->transaction(function () use ($id, $auteur): array {
            $objet = $this->dansLaCorbeille($id);
            $pdo = $this->connexion->pdo();
            $executer = static function (string $sql, array $parametres) use ($pdo): int {
                $requete = $pdo->prepare($sql);
                $requete->execute($parametres);

                return $requete->rowCount();
            };
            $fichiers = $this->photos->detacherTout(GestionObjets::TYPE, $id);
            $executer('DELETE FROM stock_regroupements_objets WHERE objet_id = :id', ['id' => $id]);
            $executer('UPDATE stock_mouvements_articles SET objet_source_id = NULL WHERE objet_source_id = :id', ['id' => $id]);
            $interventions = 'SELECT id FROM stock_interventions WHERE objet_id = :id';
            $executer("UPDATE stock_mouvements_articles SET intervention_id = NULL WHERE intervention_id IN ({$interventions})", ['id' => $id]);
            $executer("DELETE FROM stock_interventions_articles WHERE intervention_id IN ({$interventions})", ['id' => $id]);
            $executer("UPDATE stock_prets_lignes SET intervention_creee_id = NULL WHERE intervention_creee_id IN ({$interventions})", ['id' => $id]);
            $nbInterventions = $executer('DELETE FROM stock_interventions WHERE objet_id = :id', ['id' => $id]);
            $prets = $pdo->prepare('SELECT DISTINCT pret_id FROM stock_prets_lignes WHERE objet_id = :id');
            $prets->execute(['id' => $id]);
            $pretIds = array_map('intval', $prets->fetchAll(\PDO::FETCH_COLUMN));
            $nbLignes = $executer('DELETE FROM stock_prets_lignes WHERE objet_id = :id', ['id' => $id]);
            foreach ($pretIds as $pretId) {
                $executer('DELETE FROM stock_prets WHERE id = :id AND NOT EXISTS (SELECT 1 FROM stock_prets_lignes l WHERE l.pret_id = :id2)', ['id' => $pretId, 'id2' => $pretId]);
            }
            $executer('UPDATE stock_objets SET sortie_id = NULL WHERE id = :id', ['id' => $id]);
            $nbMouvements = $executer('DELETE FROM stock_mouvements_objets WHERE objet_id = :id', ['id' => $id]);
            $executer('DELETE FROM stock_objets WHERE id = :id AND supprime_le IS NOT NULL', ['id' => $id]);
            $this->journal->ecrire($auteur, GestionObjets::TYPE, 'suppression_definitive', [
                'entite_id' => $id,
                'entite_code' => $objet->code,
                'ancienne' => $objet->designation,
                'contexte' => ['photos' => \count($fichiers), 'lignes_de_pret' => $nbLignes, 'interventions' => $nbInterventions, 'mouvements' => $nbMouvements] + (null === $auteur ? ['purge_automatique' => true] : []),
            ]);

            return $fichiers;
        });
        $this->photos->effacerOrphelins($fichiers);
    }

    private function dansLaCorbeille(int $id): Objet
    {
        $objet = $this->objets->parId($id);
        if (null === $objet || !$objet->supprime) {
            throw new OperationRefusee('core.corbeille.erreurs.introuvable');
        }

        return $objet;
    }
}
