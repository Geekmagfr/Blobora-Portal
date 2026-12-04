<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Comptes du portail inscrits comme foyers de la garde-robe (`vestiaire_enfants_foyers`). */
final class FoyerDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return array<int, array{couleur: string, actif: bool, version: int, is_demo: bool}> par identifiant de compte */
    public function tous(): array
    {
        $foyers = [];
        foreach ($this->connexion->pdo()->query('SELECT utilisateur_id, couleur, actif, version, is_demo FROM vestiaire_enfants_foyers')->fetchAll() as $l) {
            $foyers[(int) $l['utilisateur_id']] = ['couleur' => (string) $l['couleur'], 'actif' => 1 === (int) $l['actif'], 'version' => (int) $l['version'], 'is_demo' => 1 === (int) $l['is_demo']];
        }

        return $foyers;
    }

    public function inscrire(int $utilisateurId, string $couleur): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO vestiaire_enfants_foyers (utilisateur_id, couleur) VALUES (:id, :couleur)')->execute(['id' => $utilisateurId, 'couleur' => $couleur]);
    }

    public function modifier(int $utilisateurId, int $version, string $couleur, bool $actif): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_foyers SET couleur = :couleur, actif = :actif, version = version + 1 WHERE utilisateur_id = :id AND version = :version');
        $requete->execute(['id' => $utilisateurId, 'version' => $version, 'couleur' => $couleur, 'actif' => $actif ? 1 : 0]);

        return 1 === $requete->rowCount();
    }
}
