<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `maison_patrimoine_comparaisons`. */
final class ComparaisonDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array<string, mixed>> */
    public function duChantier(int $chantierId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM maison_patrimoine_comparaisons WHERE chantier_id = :id ORDER BY ordre, id');
        $requete->execute(['id' => $chantierId]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null comparaison de ce chantier seulement */
    public function parId(int $id, int $chantierId): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM maison_patrimoine_comparaisons WHERE id = :id AND chantier_id = :chantier');
        $requete->execute(['id' => $id, 'chantier' => $chantierId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    public function creer(int $chantierId, int $avant, int $apres, ?string $titre): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_comparaisons (chantier_id, avant_id, apres_id, titre, ordre) VALUES (:chantier, :avant, :apres, :titre, :ordre)')
            ->execute(['chantier' => $chantierId, 'avant' => $avant, 'apres' => $apres, 'titre' => $titre, 'ordre' => Rangement::prochain($this->connexion, Rangement::COMPARAISONS, $chantierId)]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @return bool faux si la comparaison a changé entre-temps */
    public function modifier(int $id, int $version, int $avant, int $apres, ?string $titre): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_comparaisons SET avant_id = :avant, apres_id = :apres, titre = :titre, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'avant' => $avant, 'apres' => $apres, 'titre' => $titre]);

        return 1 === $requete->rowCount();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_comparaisons WHERE id = :id')->execute(['id' => $id]);
    }
}
