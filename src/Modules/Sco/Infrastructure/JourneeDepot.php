<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Tables `sco_fournitures` et `sco_signalements` : ce qui concerne un jour précis. */
final class JourneeDepot
{
    public const FOURNITURES = 'sco_fournitures';

    public const SIGNALEMENTS = 'sco_signalements';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /**
     * @param list<int> $inscriptions
     *
     * @return list<array<string, mixed>> fournitures de cette période, avec le libellé de la valeur de liste
     */
    public function fournitures(array $inscriptions, string $du, string $au): array
    {
        if ([] === $inscriptions) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare('SELECT f.*, COALESCE(v.libelle, f.libelle) AS nom FROM sco_fournitures f LEFT JOIN listes_valeurs v ON v.id = f.fourniture_id
            WHERE f.jour BETWEEN ? AND ? AND f.inscription_id IN ('.InscriptionDepot::marques($inscriptions).') ORDER BY f.jour, f.id');
        $requete->execute([$du, $au, ...$inscriptions]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * @param list<int> $inscriptions
     *
     * @return list<array<string, mixed>> signalements de cette période, dans l'ordre de saisie
     */
    public function signalements(array $inscriptions, string $du, string $au): array
    {
        if ([] === $inscriptions) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM sco_signalements WHERE jour BETWEEN ? AND ? AND inscription_id IN ('.InscriptionDepot::marques($inscriptions).') ORDER BY jour, id');
        $requete->execute([$du, $au, ...$inscriptions]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null élément de cette table et de cette inscription */
    public function parId(string $table, int $id, int $inscriptionId): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM '.self::table($table).' WHERE id = :id AND inscription_id = :inscription');
        $requete->execute(['id' => $id, 'inscription' => $inscriptionId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @param array{jour: string, fourniture_id: ?int, libelle: ?string, commentaire: ?string} $d */
    public function creerFourniture(int $inscriptionId, array $d, int $auteurId): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO sco_fournitures (inscription_id, jour, fourniture_id, libelle, commentaire, cree_par) VALUES (:inscription, :jour, :fourniture_id, :libelle, :commentaire, :auteur)')
            ->execute(['inscription' => $inscriptionId, 'auteur' => $auteurId] + $d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @param array{jour: string, type: string, debut: ?string, fin: ?string, arrivee: ?string, sortie: ?string, commentaire: ?string} $d */
    public function creerSignalement(int $inscriptionId, array $d, int $auteurId): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO sco_signalements (inscription_id, jour, type, debut, fin, arrivee, sortie, commentaire, cree_par)
            VALUES (:inscription, :jour, :type, :debut, :fin, :arrivee, :sortie, :commentaire, :auteur)')->execute(['inscription' => $inscriptionId, 'auteur' => $auteurId] + $d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function supprimer(string $table, int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM '.self::table($table).' WHERE id = :id')->execute(['id' => $id]);
    }

    private static function table(string $table): string
    {
        return \in_array($table, [self::FOURNITURES, self::SIGNALEMENTS], true) ? $table : throw new \InvalidArgumentException($table);
    }
}
