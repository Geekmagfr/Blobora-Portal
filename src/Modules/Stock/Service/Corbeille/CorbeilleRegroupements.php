<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service\Corbeille;

use PortailAsso\Core\Domain\Corbeille\CorbeilleInterface;
use PortailAsso\Core\Domain\Corbeille\ElementCorbeille;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Regroupement\Regroupement;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\RegroupementDepot;
use PortailAsso\Modules\Stock\Service\GestionRegroupements;

/**
 * Kits et lots dans la corbeille (SPECIFICATION.md §19). Mettre un ensemble à
 * la corbeille libère ses objets (comme la clôture) ; le restaurer les reprend,
 * refusé si l'un d'eux a rejoint un autre ensemble actif. La suppression
 * définitive retire sa composition ; un prêt fait pour lui le perd de vue.
 */
final class CorbeilleRegroupements implements CorbeilleInterface
{
    public function __construct(
        private readonly RegroupementDepot $regroupements,
        private readonly ObjetDepot $objets,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function type(): string
    {
        return GestionRegroupements::TYPE;
    }

    public function libelle(): string
    {
        return 'stock.corbeille.regroupements';
    }

    /**
     * @param array<string, mixed> $saisie version
     *
     * @throws OperationRefusee conflit de version
     */
    public function mettre(Regroupement $r, array $saisie, Utilisateur $auteur): void
    {
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $this->connexion->transaction(function () use ($r, $version, $auteur): void {
            $requete = $this->connexion->pdo()->prepare('UPDATE stock_regroupements SET supprime_le = UTC_TIMESTAMP(), version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
            $requete->execute(['id' => $r->id, 'version' => $version]);
            if (1 !== $requete->rowCount()) {
                throw new OperationRefusee('stock.regroupements.erreurs.conflit');
            }
            $this->regroupements->libererEnsemble($r->id);
            $this->journal->ecrire($auteur, GestionRegroupements::TYPE, 'corbeille', ['entite_id' => $r->id, 'entite_code' => $r->code, 'ancienne' => $r->nom]);
        });
    }

    public function elements(): array
    {
        $requete = $this->connexion->pdo()->query('SELECT id, code, nom, type, supprime_le FROM stock_regroupements WHERE supprime_le IS NOT NULL ORDER BY supprime_le DESC, id DESC');

        return array_map(static fn (array $l): ElementCorbeille => new ElementCorbeille(GestionRegroupements::TYPE, (int) $l['id'], (string) $l['code'], (string) $l['nom'],
            new \DateTimeImmutable((string) $l['supprime_le'], new \DateTimeZone('UTC'))), $requete ? $requete->fetchAll(\PDO::FETCH_ASSOC) : []);
    }

    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM stock_regroupements WHERE supprime_le IS NOT NULL AND supprime_le < :avant ORDER BY id');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function restaurer(int $id, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            [$code, $nom, $ensembleActif] = $this->dansLaCorbeille($id);
            if ($ensembleActif) {
                $ids = $this->regroupements->idsPresents($id);
                $this->objets->verrouiller($ids);
                $autres = $this->regroupements->ensemblesActifs($ids);
                if ([] !== $autres) {
                    throw new OperationRefusee('stock.regroupements.erreurs.reouverture', ['ensembles' => implode(', ', array_unique($autres))]);
                }
                $this->regroupements->reprendreEnsemble($id);
            }
            $this->connexion->pdo()->prepare('UPDATE stock_regroupements SET supprime_le = NULL, version = version + 1 WHERE id = :id')->execute(['id' => $id]);
            $this->journal->ecrire($auteur, GestionRegroupements::TYPE, 'restauration', ['entite_id' => $id, 'entite_code' => $code, 'nouvelle' => $nom]);
        });
    }

    public function supprimerDefinitivement(int $id, ?Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($id, $auteur): void {
            [$code, $nom] = $this->dansLaCorbeille($id);
            $pdo = $this->connexion->pdo();
            $pdo->prepare('UPDATE stock_prets SET regroupement_id = NULL WHERE regroupement_id = :id')->execute(['id' => $id]);
            $lignes = $pdo->prepare('DELETE FROM stock_regroupements_objets WHERE regroupement_id = :id');
            $lignes->execute(['id' => $id]);
            $pdo->prepare('DELETE FROM stock_regroupements WHERE id = :id AND supprime_le IS NOT NULL')->execute(['id' => $id]);
            $this->journal->ecrire($auteur, GestionRegroupements::TYPE, 'suppression_definitive', ['entite_id' => $id, 'entite_code' => $code, 'ancienne' => $nom,
                'contexte' => ['lignes' => $lignes->rowCount()] + (null === $auteur ? ['purge_automatique' => true] : [])]);
        });
    }

    /** @return array{0: string, 1: string, 2: bool} code, nom, ensemble actif à reprendre */
    private function dansLaCorbeille(int $id): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT code, nom, type, statut FROM stock_regroupements WHERE id = :id AND supprime_le IS NOT NULL');
        $requete->execute(['id' => $id]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);
        if (!\is_array($l)) {
            throw new OperationRefusee('core.corbeille.erreurs.introuvable');
        }

        return [(string) $l['code'], (string) $l['nom'], 'ensemble' === $l['type'] && 'actif' === $l['statut']];
    }
}
