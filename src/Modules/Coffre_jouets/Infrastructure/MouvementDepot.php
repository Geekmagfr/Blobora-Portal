<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `coffre_jouets_mouvements` : création, transferts, prêts, retours, sorties d'un jouet. */
final class MouvementDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function ajouter(int $jouetId, string $type, ?int $avant, ?int $apres, string $date, ?int $auteur, ?string $commentaire, bool $demo): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO coffre_jouets_mouvements (jouet_id, type, coffre_avant_id, coffre_apres_id, date, auteur_id, commentaire, is_demo)
            VALUES (:jouet, :type, :avant, :apres, :date, :auteur, :commentaire, :demo)')
            ->execute(['jouet' => $jouetId, 'type' => $type, 'avant' => $avant, 'apres' => $apres, 'date' => $date, 'auteur' => $auteur, 'commentaire' => $commentaire, 'demo' => $demo ? 1 : 0]);
    }

    /** @return list<array<string, mixed>> du plus récent au plus ancien, avec le nom des coffres */
    public function duJouet(int $jouetId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT m.*, a.nom AS coffre_avant, b.nom AS coffre_apres, u.nom_affiche AS auteur
            FROM coffre_jouets_mouvements m
            LEFT JOIN coffre_jouets_coffres a ON a.id = m.coffre_avant_id
            LEFT JOIN coffre_jouets_coffres b ON b.id = m.coffre_apres_id
            LEFT JOIN utilisateurs u ON u.id = m.auteur_id
            WHERE m.jouet_id = :jouet ORDER BY m.date DESC, m.id DESC');
        $requete->execute(['jouet' => $jouetId]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Dernier coffre connu avant la sortie (coffre d'après du dernier mouvement qui en a un). */
    public function dernierCoffre(int $jouetId): ?int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT coffre_apres_id FROM coffre_jouets_mouvements WHERE jouet_id = :jouet AND coffre_apres_id IS NOT NULL ORDER BY id DESC LIMIT 1');
        $requete->execute(['jouet' => $jouetId]);
        $id = $requete->fetchColumn();

        return false === $id || null === $id ? null : (int) $id;
    }
}
