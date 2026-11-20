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

    /** @return list<array<string, mixed>> mouvements de l'objet, du plus récent au plus ancien, avec le nom des lieux */
    public function delObjet(int $objetId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT m.id, m.type, m.date, m.commentaire, la.nom AS lieu_avant, lp.nom AS lieu_apres '
            .'FROM stock_mouvements_objets m LEFT JOIN stock_lieux la ON la.id = m.lieu_avant_id LEFT JOIN stock_lieux lp ON lp.id = m.lieu_apres_id '
            .'WHERE m.objet_id = :objet ORDER BY m.date DESC, m.id DESC');
        $requete->execute(['objet' => $objetId]);

        return array_values(array_filter($requete->fetchAll(), 'is_array'));
    }

    private function ajouter(int $objetId, string $type, ?int $avant, ?int $apres, ?string $commentaire, int $auteurId): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_mouvements_objets (objet_id, type, date, lieu_avant_id, lieu_apres_id, commentaire, cree_par) '
            .'VALUES (:objet, :type, UTC_TIMESTAMP(), :avant, :apres, :commentaire, :auteur)')
            ->execute(['objet' => $objetId, 'type' => $type, 'avant' => $avant, 'apres' => $apres, 'commentaire' => $commentaire, 'auteur' => $auteurId]);

        return (int) $pdo->lastInsertId();
    }
}
