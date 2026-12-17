<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/**
 * Table `maison_patrimoine_entretiens`. `derniere` est la plus récente entre la réalisation
 * saisie et les interventions rattachées : corriger ou retirer une intervention replanifie seul.
 */
final class EntretienDepot
{
    private const SELECT = 'SELECT m.*, e.code, e.nom AS equipement, e.date_pose,
            NULLIF(GREATEST(COALESCE(m.derniere_realisation, \'1000-01-01\'), COALESCE((SELECT MAX(i.date_intervention) FROM maison_patrimoine_interventions i WHERE i.entretien_id = m.id), \'1000-01-01\')), \'1000-01-01\') AS derniere
        FROM maison_patrimoine_entretiens m JOIN maison_patrimoine_equipements e ON e.id = m.equipement_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array<string, mixed>> entretiens de l'équipement, ou de tous hors corbeille */
    public function liste(?int $equipementId = null): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.(null === $equipementId ? ' WHERE e.supprime_le IS NULL' : ' WHERE m.equipement_id = :equipement').' ORDER BY m.operation, m.id');
        $requete->execute(null === $equipementId ? [] : ['equipement' => $equipementId]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null entretien de cet équipement seulement */
    public function parId(int $id, int $equipementId): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE m.id = :id AND m.equipement_id = :equipement');
        $requete->execute(['id' => $id, 'equipement' => $equipementId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @param array{operation: string, frequence_mois: int, derniere_realisation: ?string} $donnees */
    public function creer(int $equipementId, array $donnees): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_entretiens (equipement_id, operation, frequence_mois, derniere_realisation) VALUES (:equipement, :operation, :frequence_mois, :derniere_realisation)')
            ->execute(['equipement' => $equipementId] + $donnees);
    }

    /**
     * @param array{operation: string, frequence_mois: int, derniere_realisation: ?string} $donnees
     *
     * @return bool faux si l'entretien a changé entre-temps
     */
    public function modifier(int $id, int $version, array $donnees): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_entretiens SET operation = :operation, frequence_mois = :frequence_mois, derniere_realisation = :derniere_realisation,
            version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + $donnees);

        return 1 === $requete->rowCount();
    }

    /** « Fait » ne compte qu'une fois : la version change, un second envoi est refusé. */
    public function avancerVersion(int $id, int $version): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_entretiens SET version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version]);

        return 1 === $requete->rowCount();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_entretiens WHERE id = :id')->execute(['id' => $id]);
    }
}
