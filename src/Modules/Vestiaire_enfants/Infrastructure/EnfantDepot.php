<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Enfants (`vestiaire_enfants_enfants`) et leurs foyers ; ceux de la corbeille sont exclus partout sauf par la corbeille. */
final class EnfantDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array{id: int, prenom: string, date_naissance: ?string, actif: bool, version: int, is_demo: bool, foyers: list<int>, vetements: int, supprime_le: ?string}> */
    public function tous(bool $corbeille = false): array
    {
        $foyers = [];
        foreach ($this->connexion->pdo()->query('SELECT enfant_id, utilisateur_id FROM vestiaire_enfants_enfants_foyers')->fetchAll() as $l) {
            $foyers[(int) $l['enfant_id']][] = (int) $l['utilisateur_id'];
        }
        $enfants = [];
        foreach ($this->connexion->pdo()->query('SELECT e.*, (SELECT COUNT(*) FROM vestiaire_enfants_vetements v WHERE v.enfant_id = e.id AND v.supprime_le IS NULL) AS vetements
            FROM vestiaire_enfants_enfants e WHERE e.supprime_le IS '.($corbeille ? 'NOT ' : '').'NULL ORDER BY e.actif DESC, e.prenom')->fetchAll() as $l) {
            $enfants[] = ['id' => (int) $l['id'], 'prenom' => (string) $l['prenom'], 'date_naissance' => null !== $l['date_naissance'] ? (string) $l['date_naissance'] : null,
                'actif' => 1 === (int) $l['actif'], 'version' => (int) $l['version'], 'is_demo' => 1 === (int) $l['is_demo'],
                'foyers' => $foyers[(int) $l['id']] ?? [], 'vetements' => (int) $l['vetements'], 'supprime_le' => null !== $l['supprime_le'] ? (string) $l['supprime_le'] : null];
        }

        return $enfants;
    }

    /** @return array{id: int, prenom: string, date_naissance: ?string, actif: bool, version: int, is_demo: bool, foyers: list<int>, vetements: int, supprime_le: ?string}|null */
    public function parId(int $id, bool $corbeille = false): ?array
    {
        foreach ($this->tous($corbeille) as $e) {
            if ($e['id'] === $id) {
                return $e;
            }
        }

        return null;
    }

    public function creer(string $prenom, ?string $naissance): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO vestiaire_enfants_enfants (prenom, date_naissance) VALUES (:prenom, :naissance)')->execute(['prenom' => $prenom, 'naissance' => $naissance]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function modifier(int $id, int $version, string $prenom, ?string $naissance, bool $actif): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_enfants SET prenom = :prenom, date_naissance = :naissance, actif = :actif, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'prenom' => $prenom, 'naissance' => $naissance, 'actif' => $actif ? 1 : 0]);

        return 1 === $requete->rowCount();
    }

    /** @param list<int> $foyers */
    public function definirFoyers(int $enfantId, array $foyers): void
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('DELETE FROM vestiaire_enfants_enfants_foyers WHERE enfant_id = :id')->execute(['id' => $enfantId]);
        $insertion = $pdo->prepare('INSERT INTO vestiaire_enfants_enfants_foyers (enfant_id, utilisateur_id) VALUES (:enfant, :foyer)');
        foreach (array_unique($foyers) as $f) {
            $insertion->execute(['enfant' => $enfantId, 'foyer' => $f]);
        }
    }

    /** Tous les vêtements de l'enfant, corbeille comprise (la clé étrangère les lie). */
    public function nombreVetements(int $id): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM vestiaire_enfants_vetements WHERE enfant_id = :id');
        $requete->execute(['id' => $id]);

        return (int) $requete->fetchColumn();
    }

    public function mettreALaCorbeille(int $id, int $version): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_enfants SET supprime_le = UTC_TIMESTAMP(), version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version]);

        return 1 === $requete->rowCount();
    }

    public function restaurer(int $id): void
    {
        $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_enfants SET supprime_le = NULL, version = version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return list<int> enfants entrés dans la corbeille avant cette date (UTC) */
    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM vestiaire_enfants_enfants WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function supprimer(int $id): void
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('DELETE FROM vestiaire_enfants_enfants_foyers WHERE enfant_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM vestiaire_enfants_enfants WHERE id = :id AND supprime_le IS NOT NULL')->execute(['id' => $id]);
    }
}
