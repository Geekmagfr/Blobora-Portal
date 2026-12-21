<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `sco_devoirs`, avec la matière. */
final class DevoirDepot
{
    private const SELECT = 'SELECT d.*, m.libelle AS matiere, m.couleur AS couleur FROM sco_devoirs d LEFT JOIN listes_valeurs m ON m.id = d.matiere_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /**
     * Devoirs dont l'échéance est dans cette période (bornes comprises).
     *
     * @param list<int> $inscriptions
     *
     * @return list<array<string, mixed>> par échéance
     */
    public function entre(array $inscriptions, string $du, string $au, bool $nonFaitsSeulement = false): array
    {
        if ([] === $inscriptions) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE d.echeance BETWEEN ? AND ?'.($nonFaitsSeulement ? ' AND d.fait_le IS NULL' : '')
            .' AND d.inscription_id IN ('.InscriptionDepot::marques($inscriptions).') ORDER BY d.echeance, d.fait_le IS NOT NULL, d.id');
        $requete->execute([$du, $au, ...$inscriptions]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null */
    public function parId(int $id): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE d.id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @param array{matiere_id: ?int, consigne: string, echeance: string} $d */
    public function creer(int $inscriptionId, array $d, int $auteurId): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO sco_devoirs (inscription_id, matiere_id, consigne, echeance, cree_par) VALUES (:inscription, :matiere_id, :consigne, :echeance, :auteur)')
            ->execute(['inscription' => $inscriptionId, 'auteur' => $auteurId] + $d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @param array{matiere_id: ?int, consigne: string, echeance: string} $d */
    public function modifier(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE sco_devoirs SET matiere_id = :matiere_id, consigne = :consigne, echeance = :echeance, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + $d);

        return 1 === $requete->rowCount();
    }

    public function cocher(int $id, int $version, ?int $compteId): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE sco_devoirs SET fait_le = '.(null === $compteId ? 'NULL' : 'UTC_TIMESTAMP()').', fait_par = :compte, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'compte' => $compteId]);

        return 1 === $requete->rowCount();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM sco_devoirs WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * @param list<int> $inscriptions
     *
     * @return list<array<string, mixed>>
     */
    public function rechercher(string $texte, array $inscriptions, int $limite): array
    {
        if ([] === $inscriptions) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE d.consigne LIKE ? AND d.inscription_id IN ('.InscriptionDepot::marques($inscriptions).') ORDER BY d.echeance DESC LIMIT '.max(1, $limite));
        $requete->execute(['%'.addcslashes($texte, '%_\\').'%', ...$inscriptions]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }
}
