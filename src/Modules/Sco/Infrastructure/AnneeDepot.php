<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `sco_annees` : années scolaires, sans chevauchement (vérifié par le service). */
final class AnneeDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array<string, mixed>> de la plus récente à la plus ancienne */
    public function toutes(): array
    {
        return $this->connexion->pdo()->query('SELECT a.*, (SELECT COUNT(*) FROM sco_inscriptions i WHERE i.annee_id = a.id) AS nb_inscriptions FROM sco_annees a ORDER BY a.debut DESC')->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null */
    public function parId(int $id): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM sco_annees WHERE id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @return array<string, mixed>|null année qui contient cette date */
    public function duJour(string $jour): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM sco_annees WHERE :jour BETWEEN debut AND fin ORDER BY debut DESC LIMIT 1');
        $requete->execute(['jour' => $jour]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    public function chevauche(string $debut, string $fin, int $saufId = 0): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM sco_annees WHERE id <> :sauf AND debut <= :fin AND fin >= :debut');
        $requete->execute(['sauf' => $saufId, 'debut' => $debut, 'fin' => $fin]);

        return (int) $requete->fetchColumn() > 0;
    }

    /** @param array{libelle: string, debut: string, fin: string} $d */
    public function creer(array $d): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO sco_annees (libelle, debut, fin) VALUES (:libelle, :debut, :fin)')->execute($d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @param array{libelle: string, debut: string, fin: string} $d */
    public function modifier(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE sco_annees SET libelle = :libelle, debut = :debut, fin = :fin, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + $d);

        return 1 === $requete->rowCount();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM sco_annees WHERE id = :id')->execute(['id' => $id]);
    }
}
