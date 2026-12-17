<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `maison_patrimoine_equipements`. Le chantier d'origine n'est montré que hors corbeille. */
final class EquipementDepot
{
    public const CHAMPS = ['nom', 'piece_id', 'chantier_id', 'marque', 'modele', 'numero_serie', 'date_pose'];

    private const SELECT = 'SELECT e.*, p.nom AS piece, p.actif AS piece_active, c.code AS chantier_code, c.titre AS chantier
        FROM maison_patrimoine_equipements e LEFT JOIN maison_patrimoine_pieces p ON p.id = e.piece_id
        LEFT JOIN maison_patrimoine_chantiers c ON c.id = e.chantier_id AND c.supprime_le IS NULL';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param array{nom: string, piece_id: ?int, chantier_id: ?int, marque: ?string, modele: ?string, numero_serie: ?string, date_pose: ?string} $donnees */
    public function creer(string $code, array $donnees, ?int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_equipements (code, nom, piece_id, chantier_id, marque, modele, numero_serie, date_pose, cree_par)
            VALUES (:code, :nom, :piece_id, :chantier_id, :marque, :modele, :numero_serie, :date_pose, :auteur)')->execute(['code' => $code, 'auteur' => $auteur] + $donnees);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param array{nom: string, piece_id: ?int, chantier_id: ?int, marque: ?string, modele: ?string, numero_serie: ?string, date_pose: ?string} $donnees
     *
     * @return bool faux si la fiche a changé entre-temps
     */
    public function modifier(int $id, int $version, array $donnees): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_equipements SET nom = :nom, piece_id = :piece_id, chantier_id = :chantier_id, marque = :marque, modele = :modele,
            numero_serie = :numero_serie, date_pose = :date_pose, version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version] + $donnees);

        return 1 === $requete->rowCount();
    }

    public function definirCorbeille(int $id, bool $corbeille): void
    {
        $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_equipements SET supprime_le = '.($corbeille ? 'UTC_TIMESTAMP()' : 'NULL').', version = version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    /** Suppression définitive ; garanties, entretiens et interventions suivent (ON DELETE CASCADE). */
    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_equipements WHERE id = :id AND supprime_le IS NOT NULL')->execute(['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function parCode(string $code): ?array
    {
        return $this->lire(' WHERE e.code = BINARY :code AND e.supprime_le IS NULL', ['code' => $code])[0] ?? null;
    }

    /** @return array<string, mixed>|null équipement hors corbeille, sauf demande contraire */
    public function parId(int $id, bool $corbeilleComprise = false, bool $verrouiller = false): ?array
    {
        if ($verrouiller) {
            $this->connexion->pdo()->prepare('SELECT id FROM maison_patrimoine_equipements WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
        }

        return $this->lire(' WHERE e.id = :id'.($corbeilleComprise ? '' : ' AND e.supprime_le IS NULL'), ['id' => $id])[0] ?? null;
    }

    /**
     * Équipements par pièce puis par nom ; la recherche porte sur le nom, la marque, le modèle et le numéro de série.
     *
     * @return list<array<string, mixed>>
     */
    public function rechercher(string $texte = '', ?int $piece = null, ?int $limite = null): array
    {
        $where = ' WHERE e.supprime_le IS NULL';
        $parametres = [];
        if ('' !== $texte) {
            $where .= " AND CONCAT_WS(' ', e.nom, e.marque, e.modele, e.numero_serie) LIKE :texte";
            $parametres['texte'] = '%'.addcslashes($texte, '%_\\').'%';
        }
        if (null !== $piece) {
            $where .= ' AND e.piece_id = :piece';
            $parametres['piece'] = $piece;
        }

        return $this->lire($where.' ORDER BY p.ordre IS NULL, p.ordre, p.nom, e.nom, e.id'.(null === $limite ? '' : ' LIMIT '.max(1, $limite)), $parametres);
    }

    /** @return list<array<string, mixed>> équipements posés par ce chantier */
    public function duChantier(int $chantierId): array
    {
        return $this->lire(' WHERE e.chantier_id = :chantier AND e.supprime_le IS NULL ORDER BY e.nom, e.id', ['chantier' => $chantierId]);
    }

    /** @return list<array<string, mixed>> */
    public function dansLaCorbeille(): array
    {
        return $this->lire(' WHERE e.supprime_le IS NOT NULL ORDER BY e.supprime_le DESC', []);
    }

    /**
     * @param array<string, int|string> $parametres
     *
     * @return list<array<string, mixed>>
     */
    private function lire(string $suite, array $parametres): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.$suite);
        $requete->execute($parametres);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }
}
