<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `maison_patrimoine_garanties`. La fin se calcule dans le domaine (Echeance). */
final class GarantieDepot
{
    private const SELECT = 'SELECT g.*, e.code, e.nom AS equipement FROM maison_patrimoine_garanties g JOIN maison_patrimoine_equipements e ON e.id = g.equipement_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array<string, mixed>> garanties de l'équipement, ou de tous hors corbeille */
    public function liste(?int $equipementId = null): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.(null === $equipementId ? ' WHERE e.supprime_le IS NULL' : ' WHERE g.equipement_id = :equipement').' ORDER BY g.debut, g.id');
        $requete->execute(null === $equipementId ? [] : ['equipement' => $equipementId]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null garantie de cet équipement seulement */
    public function parId(int $id, int $equipementId): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE g.id = :id AND g.equipement_id = :equipement');
        $requete->execute(['id' => $id, 'equipement' => $equipementId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @param array{nature: string, debut: string, duree_mois: int} $donnees */
    public function creer(int $equipementId, array $donnees): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_garanties (equipement_id, nature, debut, duree_mois) VALUES (:equipement, :nature, :debut, :duree_mois)')
            ->execute(['equipement' => $equipementId] + $donnees);
    }

    /**
     * @param array{nature: string, debut: string, duree_mois: int} $donnees
     *
     * @return bool faux si la garantie a changé entre-temps
     */
    public function modifier(int $id, int $version, array $donnees): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_garanties SET nature = :nature, debut = :debut, duree_mois = :duree_mois, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + $donnees);

        return 1 === $requete->rowCount();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_garanties WHERE id = :id')->execute(['id' => $id]);
    }
}
