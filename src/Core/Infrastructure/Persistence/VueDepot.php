<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

/** Table `vues_enregistrees` : filtres de liste mémorisés sous un nom. */
final class VueDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /**
     * Vues d'une liste visibles par l'utilisateur : les siennes, puis celles partagées par les autres.
     *
     * @return list<array{id: int, nom: string, filtres: string, partagee: bool, utilisateur_id: int, auteur: string}>
     */
    public function visibles(string $cible, int $utilisateurId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT v.id, v.nom, v.filtres, v.partagee, v.utilisateur_id, u.nom_affiche AS auteur FROM vues_enregistrees v JOIN utilisateurs u ON u.id = v.utilisateur_id '
            .'WHERE v.cible = :cible AND (v.utilisateur_id = :utilisateur OR v.partagee = 1) ORDER BY v.utilisateur_id <> :utilisateur2, v.nom, v.id');
        $requete->execute(['cible' => $cible, 'utilisateur' => $utilisateurId, 'utilisateur2' => $utilisateurId]);

        return array_map(static fn (array $l): array => [
            'id' => (int) $l['id'],
            'nom' => (string) $l['nom'],
            'filtres' => (string) $l['filtres'],
            'partagee' => 1 === (int) $l['partagee'],
            'utilisateur_id' => (int) $l['utilisateur_id'],
            'auteur' => (string) $l['auteur'],
        ], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** @return array{id: int, cible: string, nom: string, partagee: bool, utilisateur_id: int}|null */
    public function parId(int $id): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id, cible, nom, partagee, utilisateur_id FROM vues_enregistrees WHERE id = :id');
        $requete->execute(['id' => $id]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? ['id' => (int) $l['id'], 'cible' => (string) $l['cible'], 'nom' => (string) $l['nom'], 'partagee' => 1 === (int) $l['partagee'], 'utilisateur_id' => (int) $l['utilisateur_id']] : null;
    }

    public function nomPris(string $cible, int $utilisateurId, string $nom): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT 1 FROM vues_enregistrees WHERE cible = :cible AND utilisateur_id = :utilisateur AND nom = :nom');
        $requete->execute(['cible' => $cible, 'utilisateur' => $utilisateurId, 'nom' => $nom]);

        return false !== $requete->fetchColumn();
    }

    public function creer(int $utilisateurId, string $cible, string $nom, string $filtres, bool $partagee): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO vues_enregistrees (utilisateur_id, cible, nom, filtres, partagee) VALUES (:utilisateur, :cible, :nom, :filtres, :partagee)')
            ->execute(['utilisateur' => $utilisateurId, 'cible' => $cible, 'nom' => $nom, 'filtres' => $filtres, 'partagee' => (int) $partagee]);

        return (int) $pdo->lastInsertId();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM vues_enregistrees WHERE id = :id')->execute(['id' => $id]);
    }
}
