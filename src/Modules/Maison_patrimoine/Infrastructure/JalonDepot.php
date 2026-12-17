<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `maison_patrimoine_jalons`. L'état se calcule dans le domaine (EtatJalon). */
final class JalonDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array<string, mixed>> */
    public function duChantier(int $chantierId): array
    {
        return $this->desChantiers([$chantierId])[$chantierId] ?? [];
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<array<string, mixed>>> chantier => jalons, dans l'ordre
     */
    public function desChantiers(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM maison_patrimoine_jalons WHERE chantier_id IN ('.implode(', ', array_fill(0, \count($ids), '?')).') ORDER BY ordre, id');
        $requete->execute($ids);
        $jalons = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $j) {
            $jalons[(int) $j['chantier_id']][] = $j;
        }

        return $jalons;
    }

    /** @return array<string, mixed>|null jalon de ce chantier seulement */
    public function parId(int $id, int $chantierId): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM maison_patrimoine_jalons WHERE id = :id AND chantier_id = :chantier');
        $requete->execute(['id' => $id, 'chantier' => $chantierId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @param array{libelle: string, date_prevue: ?string, debut_reel: ?string, fin_reelle: ?string, commentaire: ?string} $donnees */
    public function creer(int $chantierId, array $donnees): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_jalons (chantier_id, libelle, ordre, date_prevue, debut_reel, fin_reelle, commentaire)
            VALUES (:chantier, :libelle, :ordre, :date_prevue, :debut_reel, :fin_reelle, :commentaire)')
            ->execute(['chantier' => $chantierId, 'ordre' => Rangement::prochain($this->connexion, Rangement::JALONS, $chantierId)] + $donnees);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param array{libelle: string, date_prevue: ?string, debut_reel: ?string, fin_reelle: ?string, commentaire: ?string} $donnees
     *
     * @return bool faux si le jalon a changé entre-temps
     */
    public function modifier(int $id, int $version, array $donnees): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_jalons SET libelle = :libelle, date_prevue = :date_prevue, debut_reel = :debut_reel, fin_reelle = :fin_reelle,
            commentaire = :commentaire, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + $donnees);

        return 1 === $requete->rowCount();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_jalons WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * Jalons non terminés prévus jusqu'à cette date, des chantiers envisagés ou en cours
     * (hors corbeille) : en retard et proches.
     *
     * @return list<array<string, mixed>> avec `code` et `titre` du chantier, du plus ancien au plus récent
     */
    public function prevusJusquAu(string $date): array
    {
        $requete = $this->connexion->pdo()->prepare("SELECT j.*, c.code, c.titre FROM maison_patrimoine_jalons j JOIN maison_patrimoine_chantiers c ON c.id = j.chantier_id
            WHERE c.supprime_le IS NULL AND c.etat IN ('envisage', 'en_cours') AND j.fin_reelle IS NULL AND j.date_prevue <= :date ORDER BY j.date_prevue, c.titre, j.ordre, j.id");
        $requete->execute(['date' => $date]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null prochain jalon daté, à partir d'aujourd'hui, des chantiers ouverts */
    public function prochain(string $aujourdhui): ?array
    {
        $requete = $this->connexion->pdo()->prepare("SELECT j.*, c.code, c.titre FROM maison_patrimoine_jalons j JOIN maison_patrimoine_chantiers c ON c.id = j.chantier_id
            WHERE c.supprime_le IS NULL AND c.etat IN ('envisage', 'en_cours') AND j.fin_reelle IS NULL AND j.date_prevue >= :jour ORDER BY j.date_prevue, j.ordre, j.id LIMIT 1");
        $requete->execute(['jour' => $aujourdhui]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }
}
