<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;

/** Table `maison_patrimoine_lignes` : à n'appeler que pour un compte qui a `maison_patrimoine.finances`. */
final class LigneDepot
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
     * @return array<int, list<array<string, mixed>>> chantier => lignes, par nature puis par date
     */
    public function desChantiers(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM maison_patrimoine_lignes WHERE chantier_id IN ('.implode(', ', array_fill(0, \count($ids), '?')).")
            ORDER BY FIELD(nature, 'devis', 'facture', 'avoir', 'paiement', 'aide'), date_ligne IS NULL, date_ligne, id");
        $requete->execute($ids);
        $lignes = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $lignes[(int) $l['chantier_id']][] = $l;
        }

        return $lignes;
    }

    /** @return array<string, mixed>|null ligne de ce chantier seulement */
    public function parId(int $id, int $chantierId): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM maison_patrimoine_lignes WHERE id = :id AND chantier_id = :chantier');
        $requete->execute(['id' => $id, 'chantier' => $chantierId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @param array{libelle: string, tiers_id: ?int, reference: ?string, date_ligne: ?string, montant: int, etat: ?string, solde: bool, devis_id: ?int} $d */
    public function creer(int $chantierId, string $nature, array $d, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_lignes (chantier_id, nature, libelle, tiers_id, reference, date_ligne, montant, etat, solde, devis_id, cree_par)
            VALUES (:chantier, :nature, :libelle, :tiers_id, :reference, :date_ligne, :montant, :etat, :solde, :devis_id, :auteur)')
            ->execute(['chantier' => $chantierId, 'nature' => $nature, 'auteur' => $auteur] + self::valeurs($d));

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param array{libelle: string, tiers_id: ?int, reference: ?string, date_ligne: ?string, montant: int, etat: ?string, solde: bool, devis_id: ?int} $d
     *
     * @return bool faux si la ligne a changé entre-temps
     */
    public function modifier(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_lignes SET libelle = :libelle, tiers_id = :tiers_id, reference = :reference, date_ligne = :date_ligne, montant = :montant,
            etat = :etat, solde = :solde, devis_id = :devis_id, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + self::valeurs($d));

        return 1 === $requete->rowCount();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_lignes WHERE id = :id')->execute(['id' => $id]);
    }

    /** Factures, avoirs et paiements rattachés à ce devis. */
    public function nombreRattachees(int $devisId): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM maison_patrimoine_lignes WHERE devis_id = :id');
        $requete->execute(['id' => $devisId]);

        return (int) $requete->fetchColumn();
    }

    public function nombreDuChantier(int $chantierId): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM maison_patrimoine_lignes WHERE chantier_id = :id');
        $requete->execute(['id' => $chantierId]);

        return (int) $requete->fetchColumn();
    }

    /**
     * @param array{libelle: string, tiers_id: ?int, reference: ?string, date_ligne: ?string, montant: int, etat: ?string, solde: bool, devis_id: ?int} $d
     *
     * @return array<string, mixed>
     */
    private static function valeurs(array $d): array
    {
        return ['montant' => Montant::versBase($d['montant']), 'solde' => $d['solde'] ? 1 : 0] + $d;
    }
}
