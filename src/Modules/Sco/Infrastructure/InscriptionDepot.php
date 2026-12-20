<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `sco_inscriptions`, avec l'année et le niveau. La visibilité de l'enfant est vérifiée par le service. */
final class InscriptionDepot
{
    private const SELECT = 'SELECT i.*, a.libelle AS annee, a.debut AS annee_debut, a.fin AS annee_fin, n.libelle AS niveau, n.ordre AS niveau_ordre
        FROM sco_inscriptions i JOIN sco_annees a ON a.id = i.annee_id JOIN listes_valeurs n ON n.id = i.niveau_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return array<string, mixed>|null hors corbeille */
    public function parCode(string $code): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE i.code = :code AND i.supprime_le IS NULL');
        $requete->execute(['code' => $code]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @return array<string, mixed>|null corbeille comprise */
    public function parId(int $id): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE i.id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /**
     * @param list<int> $enfants
     *
     * @return list<array<string, mixed>> hors corbeille, de la plus récente à la plus ancienne
     */
    public function desEnfants(array $enfants): array
    {
        if ([] === $enfants) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE i.supprime_le IS NULL AND i.enfant_id IN ('.self::marques($enfants).') ORDER BY a.debut DESC, i.enfant_id');
        $requete->execute($enfants);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Inscriptions, hors corbeille, de l'année qui contient cette date.
     *
     * @param list<int> $enfants
     *
     * @return array<int, array<string, mixed>> enfant => inscription
     */
    public function duJour(array $enfants, string $jour): array
    {
        if ([] === $enfants) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE i.supprime_le IS NULL AND a.debut <= ? AND a.fin >= ? AND i.enfant_id IN ('.self::marques($enfants).')');
        $requete->execute([$jour, $jour, ...$enfants]);
        $parEnfant = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $i) {
            $parEnfant[(int) $i['enfant_id']] = $i;
        }

        return $parEnfant;
    }

    public function existe(int $enfantId, int $anneeId, int $saufId = 0): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM sco_inscriptions WHERE enfant_id = :enfant AND annee_id = :annee AND id <> :sauf AND supprime_le IS NULL');
        $requete->execute(['enfant' => $enfantId, 'annee' => $anneeId, 'sauf' => $saufId]);

        return (int) $requete->fetchColumn() > 0;
    }

    /** @param array<string, mixed> $d */
    public function creer(string $code, int $enfantId, array $d, int $auteurId): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO sco_inscriptions (code, enfant_id, annee_id, niveau_id, classe, etablissement_id, enseignant_id, alternance, semaine_a, cree_par)
            VALUES (:code, :enfant, :annee_id, :niveau_id, :classe, :etablissement_id, :enseignant_id, :alternance, :semaine_a, :auteur)')
            ->execute(['code' => $code, 'enfant' => $enfantId, 'auteur' => $auteurId] + $d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @param array<string, mixed> $d */
    public function modifier(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE sco_inscriptions SET annee_id = :annee_id, niveau_id = :niveau_id, classe = :classe, etablissement_id = :etablissement_id,
            enseignant_id = :enseignant_id, alternance = :alternance, semaine_a = :semaine_a, version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version] + $d);

        return 1 === $requete->rowCount();
    }

    public function definirCorbeille(int $id, bool $dedans): void
    {
        $this->connexion->pdo()->prepare('UPDATE sco_inscriptions SET supprime_le = '.($dedans ? 'UTC_TIMESTAMP()' : 'NULL').', version = version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM sco_inscriptions WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function dansLaCorbeille(): array
    {
        return $this->connexion->pdo()->query(self::SELECT.' WHERE i.supprime_le IS NOT NULL ORDER BY i.supprime_le DESC')->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Nombre d'inscriptions de l'enfant, corbeille comprise. */
    public function nombreDeLEnfant(int $enfantId): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM sco_inscriptions WHERE enfant_id = :enfant');
        $requete->execute(['enfant' => $enfantId]);

        return (int) $requete->fetchColumn();
    }

    /**
     * Nom de classe contenant ce texte, parmi ces enfants.
     *
     * @param list<int> $enfants
     *
     * @return list<array<string, mixed>>
     */
    public function rechercher(string $texte, array $enfants, int $limite): array
    {
        if ([] === $enfants) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE i.supprime_le IS NULL AND i.classe LIKE ? AND i.enfant_id IN ('.self::marques($enfants).') ORDER BY a.debut DESC LIMIT '.max(1, $limite));
        $requete->execute(['%'.addcslashes($texte, '%_\\').'%', ...$enfants]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return list<array<string, mixed>> inscriptions où figure ce tiers (établissement ou enseignant) */
    public function duTiers(int $tiersId): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE i.supprime_le IS NULL AND (i.etablissement_id = :e OR i.enseignant_id = :p
            OR EXISTS (SELECT 1 FROM sco_creneaux c WHERE c.inscription_id = i.id AND c.enseignant_id = :c)) ORDER BY a.debut DESC LIMIT 50');
        $requete->execute(['e' => $tiersId, 'p' => $tiersId, 'c' => $tiersId]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @param list<int> $ids */
    public static function marques(array $ids): string
    {
        return implode(', ', array_fill(0, \count($ids), '?'));
    }
}
