<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `maison_patrimoine_photos` : ce que le module ajoute à une photo du noyau. */
final class PhotoChantierDepot
{
    private const SELECT = 'SELECT p.*, pi.nom AS piece, j.libelle AS jalon, (SELECT COUNT(*) FROM maison_patrimoine_comparaisons c WHERE c.avant_id = p.id OR c.apres_id = p.id) AS nb_comparaisons
        FROM maison_patrimoine_photos p LEFT JOIN maison_patrimoine_pieces pi ON pi.id = p.piece_id LEFT JOIN maison_patrimoine_jalons j ON j.id = p.jalon_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array<string, mixed>> par date de prise de vue */
    public function duChantier(int $chantierId): array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE p.chantier_id = :id ORDER BY p.prise_le, p.id');
        $requete->execute(['id' => $chantierId]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null photo de ce chantier seulement */
    public function parId(int $id, int $chantierId): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE p.id = :id AND p.chantier_id = :chantier');
        $requete->execute(['id' => $id, 'chantier' => $chantierId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    public function nombre(int $chantierId): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM maison_patrimoine_photos WHERE chantier_id = :id');
        $requete->execute(['id' => $chantierId]);

        return (int) $requete->fetchColumn();
    }

    /** @param array{moment: string, prise_le: string, piece_id: ?int, jalon_id: ?int, legende: ?string} $d */
    public function ajouter(int $chantierId, int $photoId, array $d): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_photos (chantier_id, photo_id, moment, prise_le, piece_id, jalon_id, legende) VALUES (:chantier, :photo, :moment, :prise_le, :piece_id, :jalon_id, :legende)')
            ->execute(['chantier' => $chantierId, 'photo' => $photoId] + $d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param array{moment: string, prise_le: string, piece_id: ?int, jalon_id: ?int, legende: ?string} $d
     *
     * @return bool faux si la photo a changé entre-temps
     */
    public function modifier(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_photos SET moment = :moment, prise_le = :prise_le, piece_id = :piece_id, jalon_id = :jalon_id, legende = :legende, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + $d);

        return 1 === $requete->rowCount();
    }

    /** @return list<array<string, mixed>> dernières photos ajoutées, avec `code` et `titre` du chantier */
    public function recentes(int $limite): array
    {
        return $this->connexion->pdo()->query('SELECT p.*, c.code, c.titre FROM maison_patrimoine_photos p JOIN maison_patrimoine_chantiers c ON c.id = p.chantier_id
            WHERE c.supprime_le IS NULL ORDER BY p.id DESC LIMIT '.max(1, $limite))->fetchAll(\PDO::FETCH_ASSOC);
    }
}
