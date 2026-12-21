<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Tables `maison_patrimoine_cahiers` et `maison_patrimoine_rubriques` : un cahier au plus par chantier. */
final class CahierDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return array<string, mixed>|null `parametres` décodés */
    public function duChantier(int $chantierId): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM maison_patrimoine_cahiers WHERE chantier_id = :chantier');
        $requete->execute(['chantier' => $chantierId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);
        if (!\is_array($ligne)) {
            return null;
        }
        $parametres = json_decode((string) $ligne['parametres'], true);

        return ['parametres' => \is_array($parametres) ? $parametres : []] + $ligne;
    }

    /**
     * @param array<string, float|string>|null $parametres
     *
     * @return bool faux si le chantier a déjà un cahier
     */
    public function creer(int $chantierId, ?string $plan, ?array $parametres, int $auteurId): bool
    {
        $requete = $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_cahiers (chantier_id, plan, parametres, cree_par) VALUES (:chantier, :plan, :parametres, :auteur)
            ON DUPLICATE KEY UPDATE id = id');
        $requete->execute(['chantier' => $chantierId, 'plan' => $plan, 'parametres' => self::json($parametres), 'auteur' => $auteurId]);

        return 1 === $requete->rowCount();
    }

    /**
     * @param array<string, float|string>|null $parametres
     *
     * @return bool faux si le cahier a changé entre-temps
     */
    public function definirPlan(int $id, int $version, ?string $plan, ?array $parametres): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_cahiers SET plan = :plan, parametres = :parametres, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'plan' => $plan, 'parametres' => self::json($parametres)]);

        return 1 === $requete->rowCount();
    }

    /** @return list<array<string, mixed>> dans l'ordre */
    public function rubriques(int $chantierId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM maison_patrimoine_rubriques WHERE chantier_id = :chantier ORDER BY ordre, id');
        $requete->execute(['chantier' => $chantierId]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null rubrique de ce chantier seulement */
    public function rubrique(int $id, int $chantierId): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM maison_patrimoine_rubriques WHERE id = :id AND chantier_id = :chantier');
        $requete->execute(['id' => $id, 'chantier' => $chantierId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @param array{titre: string, contenu: ?string, photo_id: ?int} $d */
    public function ajouterRubrique(int $chantierId, array $d): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO maison_patrimoine_rubriques (chantier_id, ordre, titre, contenu, photo_id) VALUES (:chantier, :ordre, :titre, :contenu, :photo_id)')
            ->execute(['chantier' => $chantierId, 'ordre' => Rangement::prochain($this->connexion, Rangement::RUBRIQUES, $chantierId)] + $d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param array{titre: string, contenu: ?string, photo_id: ?int} $d
     *
     * @return bool faux si la rubrique a changé entre-temps
     */
    public function modifierRubrique(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE maison_patrimoine_rubriques SET titre = :titre, contenu = :contenu, photo_id = :photo_id, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + $d);

        return 1 === $requete->rowCount();
    }

    public function supprimerRubrique(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM maison_patrimoine_rubriques WHERE id = :id')->execute(['id' => $id]);
    }

    /** @param array<string, float|string>|null $parametres */
    private static function json(?array $parametres): ?string
    {
        return null === $parametres ? null : json_encode($parametres, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }
}
