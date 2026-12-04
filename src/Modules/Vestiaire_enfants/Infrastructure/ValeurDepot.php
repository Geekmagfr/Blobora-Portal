<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Vestiaire_enfants\Domain\Listes;

/** Valeurs des listes administrées (`vestiaire_enfants_valeurs`). */
final class ValeurDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array{id: int, liste: string, libelle: string, grille: ?string, portee: string, ordre: int, actif: bool, version: int, is_demo: bool, utilisations: int}> */
    public function deLaListe(string $liste, bool $activesSeulement = false): array
    {
        $colonne = ['categorie' => 'categorie_id', 'taille' => 'taille_id', 'age' => 'age_id', 'marque' => 'marque_id', 'couleur' => 'couleur_id', 'etat' => 'etat_id'][$liste] ?? null;
        if (null === $colonne) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare("SELECT x.*, (SELECT COUNT(*) FROM vestiaire_enfants_vetements v WHERE v.{$colonne} = x.id) AS utilisations
            FROM vestiaire_enfants_valeurs x WHERE x.liste = :liste".($activesSeulement ? ' AND x.actif = 1' : '').' ORDER BY x.portee, x.ordre, x.id');
        $requete->execute(['liste' => $liste]);

        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'liste' => (string) $l['liste'], 'libelle' => (string) $l['libelle'],
            'grille' => null !== $l['grille'] ? (string) $l['grille'] : null, 'portee' => (string) $l['portee'], 'ordre' => (int) $l['ordre'],
            'actif' => 1 === (int) $l['actif'], 'version' => (int) $l['version'], 'is_demo' => 1 === (int) $l['is_demo'], 'utilisations' => (int) $l['utilisations']],
            array_values(array_filter($requete->fetchAll(), 'is_array')));
    }

    /** @return array{id: int, liste: string, libelle: string, grille: ?string, portee: string, actif: bool, version: int}|null */
    public function parId(int $id): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM vestiaire_enfants_valeurs WHERE id = :id');
        $requete->execute(['id' => $id]);
        $l = $requete->fetch();

        return \is_array($l) ? ['id' => (int) $l['id'], 'liste' => (string) $l['liste'], 'libelle' => (string) $l['libelle'], 'grille' => null !== $l['grille'] ? (string) $l['grille'] : null,
            'portee' => (string) $l['portee'], 'actif' => 1 === (int) $l['actif'], 'version' => (int) $l['version']] : null;
    }

    /** @return list<string> clés de comparaison des libellés existants (même liste, même portée) */
    public function clesExistantes(string $liste, string $portee): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT libelle FROM vestiaire_enfants_valeurs WHERE liste = :liste AND portee = :portee');
        $requete->execute(['liste' => $liste, 'portee' => $portee]);

        return array_map(static fn (mixed $l): string => Listes::cle((string) $l), $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function ajouter(string $liste, string $libelle, ?string $grille): int
    {
        $portee = Listes::portee($liste, $grille);
        $ordre = $this->connexion->pdo()->prepare('SELECT COALESCE(MAX(ordre), 0) + 10 FROM vestiaire_enfants_valeurs WHERE liste = :liste AND portee = :portee');
        $ordre->execute(['liste' => $liste, 'portee' => $portee]);
        $this->connexion->pdo()->prepare('INSERT INTO vestiaire_enfants_valeurs (liste, libelle, grille, portee, ordre) VALUES (:liste, :libelle, :grille, :portee, :ordre)')
            ->execute(['liste' => $liste, 'libelle' => $libelle, 'grille' => $grille, 'portee' => $portee, 'ordre' => (int) $ordre->fetchColumn()]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function modifier(int $id, int $version, string $libelle, ?string $grille, bool $actif): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_valeurs SET libelle = :libelle, grille = :grille, actif = :actif, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'libelle' => $libelle, 'grille' => $grille, 'actif' => $actif ? 1 : 0]);

        return 1 === $requete->rowCount();
    }

    /** Échange l'ordre avec la voisine (même liste, même portée). */
    public function deplacer(int $id, int $sens): bool
    {
        $valeur = $this->connexion->pdo()->prepare('SELECT liste, portee, ordre FROM vestiaire_enfants_valeurs WHERE id = :id');
        $valeur->execute(['id' => $id]);
        $v = $valeur->fetch();
        if (!\is_array($v)) {
            return false;
        }
        $voisine = $this->connexion->pdo()->prepare('SELECT id, ordre FROM vestiaire_enfants_valeurs WHERE liste = :liste AND portee = :portee AND '
            .($sens < 0 ? 'ordre < :ordre ORDER BY ordre DESC' : 'ordre > :ordre ORDER BY ordre').' LIMIT 1');
        $voisine->execute(['liste' => $v['liste'], 'portee' => $v['portee'], 'ordre' => $v['ordre']]);
        $w = $voisine->fetch();
        if (!\is_array($w)) {
            return false;
        }
        $maj = $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_valeurs SET ordre = :ordre WHERE id = :id');
        $maj->execute(['ordre' => $w['ordre'], 'id' => $id]);
        $maj->execute(['ordre' => $v['ordre'], 'id' => $w['id']]);

        return true;
    }

    public function utilisations(int $id): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM vestiaire_enfants_vetements WHERE :id IN (categorie_id, taille_id, age_id, marque_id, couleur_id, etat_id)');
        $requete->execute(['id' => $id]);

        return (int) $requete->fetchColumn();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM vestiaire_enfants_valeurs WHERE id = :id')->execute(['id' => $id]);
    }
}
