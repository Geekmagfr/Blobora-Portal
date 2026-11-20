<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;

/** Table `stock_mouvements_objets` (ajout seul par l'application). */
final class MouvementObjetDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function entree(int $objetId, int $lieuId, ?string $commentaire, int $auteurId): int
    {
        return $this->ajouter($objetId, 'entree', null, $lieuId, $commentaire, $auteurId);
    }

    public function changementLieu(int $objetId, int $avant, int $apres, ?string $commentaire, int $auteurId): int
    {
        return $this->ajouter($objetId, 'changement_lieu', $avant, $apres, $commentaire, $auteurId);
    }

    /** Dépôt d'un objet confié (création ou nouveau dépôt) : son propriétaire l'apporte. */
    public function depotConfie(int $objetId, ?int $avant, int $lieuId, int $proprietaireId, ?string $commentaire, int $auteurId): int
    {
        return $this->ajouter($objetId, 'depot_confie', $avant, $lieuId, $commentaire, $auteurId, $proprietaireId);
    }

    /** Restitution au propriétaire : sortie du lieu, type de sortie « Rendu au propriétaire ». */
    public function retourProprietaire(int $objetId, int $lieuId, int $proprietaireId, ?int $typeSortieId, ?string $commentaire, int $auteurId): int
    {
        return $this->ajouter($objetId, 'retour_proprietaire', $lieuId, null, $commentaire, $auteurId, $proprietaireId, $typeSortieId);
    }

    /** Sortie définitive : quitte son lieu vers un tiers (obligatoire selon le type), à une date, avec un prix pour une vente. */
    public function sortie(int $objetId, int $lieuId, int $typeSortieId, ?int $tiersId, ?string $prix, \DateTimeImmutable $date, ?string $commentaire, int $auteurId): int
    {
        $id = $this->ajouter($objetId, 'sortie', $lieuId, null, $commentaire, $auteurId, $tiersId, $typeSortieId, $date);
        if (null !== $prix) {
            $this->connexion->pdo()->prepare('UPDATE stock_mouvements_objets SET prix = :prix WHERE id = :id')->execute(['id' => $id, 'prix' => $prix]);
        }

        return $id;
    }

    /** Annulation d'une sortie : l'objet revient dans son lieu. */
    public function annulationSortie(int $objetId, int $lieuId, ?string $commentaire, int $auteurId): int
    {
        return $this->ajouter($objetId, 'annulation_sortie', null, $lieuId, $commentaire, $auteurId);
    }

    /** @return array{id: int, type_sortie_id: int, type_sortie: string, type_code: string, tiers_id: ?int, prix: ?string, date_effet: string, commentaire: ?string, auteur: string}|null */
    public function detailSortie(int $mouvementId): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT m.id, m.type_sortie_id, t.libelle AS type_sortie, t.code AS type_code, m.tiers_id, m.prix, m.date_effet, m.commentaire, u.nom_affiche AS auteur '
            .'FROM stock_mouvements_objets m JOIN listes_valeurs t ON t.id = m.type_sortie_id JOIN utilisateurs u ON u.id = m.cree_par WHERE m.id = :id');
        $requete->execute(['id' => $mouvementId]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? ['id' => (int) $l['id'], 'type_sortie_id' => (int) $l['type_sortie_id'], 'type_sortie' => (string) $l['type_sortie'], 'type_code' => (string) $l['type_code'],
            'tiers_id' => null === $l['tiers_id'] ? null : (int) $l['tiers_id'], 'prix' => null === $l['prix'] ? null : (string) $l['prix'],
            'date_effet' => (string) $l['date_effet'], 'commentaire' => null === $l['commentaire'] ? null : (string) $l['commentaire'], 'auteur' => (string) $l['auteur']] : null;
    }

    /** @return list<array<string, mixed>> mouvements de l'objet, du plus récent au plus ancien, avec le nom des lieux */
    public function delObjet(int $objetId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT m.id, m.type, m.date, m.commentaire, la.nom AS lieu_avant, lp.nom AS lieu_apres '
            .'FROM stock_mouvements_objets m LEFT JOIN stock_lieux la ON la.id = m.lieu_avant_id LEFT JOIN stock_lieux lp ON lp.id = m.lieu_apres_id '
            .'WHERE m.objet_id = :objet ORDER BY m.date DESC, m.id DESC');
        $requete->execute(['objet' => $objetId]);

        return array_values(array_filter($requete->fetchAll(), 'is_array'));
    }

    private function ajouter(int $objetId, string $type, ?int $avant, ?int $apres, ?string $commentaire, int $auteurId, ?int $tiersId = null, ?int $typeSortieId = null, ?\DateTimeImmutable $dateEffet = null): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_mouvements_objets (objet_id, type, date, date_effet, lieu_avant_id, lieu_apres_id, tiers_id, type_sortie_id, commentaire, cree_par) '
            .'VALUES (:objet, :type, UTC_TIMESTAMP(), :effet, :avant, :apres, :tiers, :sortie, :commentaire, :auteur)')
            ->execute(['objet' => $objetId, 'type' => $type, 'effet' => $dateEffet?->format('Y-m-d'), 'avant' => $avant, 'apres' => $apres, 'tiers' => $tiersId, 'sortie' => $typeSortieId,
                'commentaire' => $commentaire, 'auteur' => $auteurId]);

        return (int) $pdo->lastInsertId();
    }
}
