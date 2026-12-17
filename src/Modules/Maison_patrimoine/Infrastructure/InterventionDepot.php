<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\Rattachement;

/**
 * Table `maison_patrimoine_interventions`.
 *
 * Le coût ne figure **jamais** dans les lignes renvoyées : il se lit à part (couts()),
 * seulement pour un compte qui a `maison_patrimoine.finances`.
 */
final class InterventionDepot
{
    private const SELECT = 'SELECT i.id, i.equipement_id, i.chantier_id, i.entretien_id, i.date_intervention, i.tiers_id, i.description, i.version, i.is_demo, i.cree_le, m.operation
        FROM maison_patrimoine_interventions i LEFT JOIN maison_patrimoine_entretiens m ON m.id = i.entretien_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array<string, mixed>> de la plus récente à la plus ancienne */
    public function de(Rattachement $r): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE i.'.$r->colonne().' = :id ORDER BY i.date_intervention DESC, i.id DESC');
        $requete->execute(['id' => $r->id]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null intervention de cette fiche seulement */
    public function parId(int $id, Rattachement $r): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE i.id = :id AND i.'.$r->colonne().' = :fiche');
        $requete->execute(['id' => $id, 'fiche' => $r->id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    public function verrouiller(int $id): void
    {
        $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_interventions WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
    }

    /** @param array{date_intervention: string, entretien_id: ?int, tiers_id: ?int, description: string} $donnees */
    public function creer(Rattachement $r, array $donnees, ?int $cout, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_interventions ('.$r->colonne().', date_intervention, entretien_id, tiers_id, description, cout, cree_par)
            VALUES (:fiche, :date_intervention, :entretien_id, :tiers_id, :description, :cout, :auteur)')
            ->execute(['fiche' => $r->id, 'cout' => Montant::versBase($cout), 'auteur' => $auteur] + $donnees);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param array{date_intervention: string, entretien_id: ?int, tiers_id: ?int, description: string} $donnees
     *
     * @return bool faux si l'intervention a changé entre-temps
     */
    public function modifier(int $id, int $version, array $donnees): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_interventions SET date_intervention = :date_intervention, entretien_id = :entretien_id, tiers_id = :tiers_id,
            description = :description, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + $donnees);

        return 1 === $requete->rowCount();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_interventions WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return list<int> */
    public function ids(Rattachement $r): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_interventions WHERE '.$r->colonne().' = :id');
        $requete->execute(['id' => $r->id]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Existence d'un coût, sans sa valeur : protège la corbeille et la suppression (SPECIFICATION §13). */
    public function porteUnCout(Rattachement $r, ?int $id = null): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM maison_patrimoine_interventions WHERE '.$r->colonne().' = :fiche AND cout IS NOT NULL'.(null === $id ? '' : ' AND id = :id'));
        $requete->execute(['fiche' => $r->id] + (null === $id ? [] : ['id' => $id]));

        return (int) $requete->fetchColumn() > 0;
    }

    /** @return array<int, ?int> coûts en centimes : seulement pour un compte qui a `finances` */
    public function couts(Rattachement $r): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id, cout FROM maison_patrimoine_interventions WHERE '.$r->colonne().' = :id');
        $requete->execute(['id' => $r->id]);
        $couts = [];
        foreach ($requete->fetchAll(\PDO::FETCH_NUM) as [$id, $cout]) {
            $couts[(int) $id] = Montant::depuisBase($cout);
        }

        return $couts;
    }

    public function definirCout(int $id, ?int $cout): void
    {
        $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_interventions SET cout = :cout WHERE id = :id')->execute(['id' => $id, 'cout' => Montant::versBase($cout)]);
    }
}
