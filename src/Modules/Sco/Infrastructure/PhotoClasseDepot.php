<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/**
 * Tables `sco_photos_classe`, `sco_photos_classe_inscriptions` et `sco_photos_classe_reperes`.
 * La visibilité (au moins un enfant visible parmi les inscriptions hors corbeille) est appliquée ici par les enfants passés, et par le service.
 */
final class PhotoClasseDepot
{
    private const SELECT = 'SELECT p.*, a.libelle AS annee, a.debut AS annee_debut, a.fin AS annee_fin FROM sco_photos_classe p JOIN sco_annees a ON a.id = p.annee_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /**
     * Photos hors corbeille portées par au moins une inscription (hors corbeille) de ces enfants, de la plus récente à la plus ancienne.
     *
     * @param list<int> $enfants
     *
     * @return list<array<string, mixed>>
     */
    public function desEnfants(array $enfants): array
    {
        if ([] === $enfants) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE p.supprime_le IS NULL AND EXISTS (SELECT 1 FROM sco_photos_classe_inscriptions pi
            JOIN sco_inscriptions i ON i.id = pi.inscription_id WHERE pi.photo_id = p.id AND i.supprime_le IS NULL AND i.enfant_id IN ('.InscriptionDepot::marques($enfants).'))
            ORDER BY a.debut DESC, COALESCE(p.jour, DATE(p.cree_le)) DESC, p.id DESC');
        $requete->execute($enfants);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null hors corbeille */
    public function parCode(string $code): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE p.code = :code AND p.supprime_le IS NULL');
        $requete->execute(['code' => $code]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @return array<string, mixed>|null corbeille comprise */
    public function parId(int $id): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE p.id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /**
     * Inscriptions hors corbeille qui portent ces photos, avec l'enfant, le niveau, la classe et l'établissement.
     *
     * @param list<int> $photos
     *
     * @return array<int, list<array<string, mixed>>> photo => inscriptions
     */
    public function inscriptions(array $photos): array
    {
        if ([] === $photos) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare('SELECT pi.photo_id, i.id, i.code, i.enfant_id, i.classe, i.etablissement_id, n.libelle AS niveau
            FROM sco_photos_classe_inscriptions pi JOIN sco_inscriptions i ON i.id = pi.inscription_id JOIN listes_valeurs n ON n.id = i.niveau_id
            WHERE i.supprime_le IS NULL AND pi.photo_id IN ('.InscriptionDepot::marques($photos).') ORDER BY n.ordre, i.id');
        $requete->execute($photos);
        $liste = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $liste[(int) $l['photo_id']][] = $l;
        }

        return $liste;
    }

    /** @return list<int> toutes les inscriptions de la photo, corbeille comprise */
    public function idsInscriptions(int $photo): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT inscription_id FROM sco_photos_classe_inscriptions WHERE photo_id = :photo ORDER BY inscription_id');
        $requete->execute(['photo' => $photo]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @param array{titre: string, jour: ?string} $d */
    public function creer(string $code, int $anneeId, array $d, int $auteurId, bool $demo = false): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO sco_photos_classe (code, annee_id, titre, jour, cree_par, is_demo) VALUES (:code, :annee, :titre, :jour, :auteur, :demo)')
            ->execute(['code' => $code, 'annee' => $anneeId, 'auteur' => $auteurId, 'demo' => $demo ? 1 : 0] + $d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @param array{titre: string, jour: ?string} $d */
    public function modifier(int $id, int $version, int $anneeId, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE sco_photos_classe SET annee_id = :annee, titre = :titre, jour = :jour, version = version + 1
            WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version, 'annee' => $anneeId] + $d);

        return 1 === $requete->rowCount();
    }

    /** @param list<int> $inscriptions remplace les inscriptions de la photo */
    public function lier(int $photo, array $inscriptions, bool $demo = false): void
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('DELETE FROM sco_photos_classe_inscriptions WHERE photo_id = :photo')->execute(['photo' => $photo]);
        $ajout = $pdo->prepare('INSERT INTO sco_photos_classe_inscriptions (photo_id, inscription_id, is_demo) VALUES (:photo, :inscription, :demo)');
        foreach (array_unique($inscriptions) as $i) {
            $ajout->execute(['photo' => $photo, 'inscription' => $i, 'demo' => $demo ? 1 : 0]);
        }
    }

    /** @return list<int> photos que cette seule inscription porte : elles partent avec elle */
    public function seulementDe(int $inscription): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT photo_id FROM sco_photos_classe_inscriptions GROUP BY photo_id HAVING COUNT(*) = 1 AND MAX(inscription_id) = :inscription');
        $requete->execute(['inscription' => $inscription]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @return list<int> */
    public function idsDeDemonstration(): array
    {
        return array_map('intval', $this->connexion->pdo()->query('SELECT id FROM sco_photos_classe WHERE is_demo = 1')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function definirCorbeille(int $id, bool $dedans): void
    {
        $this->connexion->pdo()->prepare('UPDATE sco_photos_classe SET supprime_le = '.($dedans ? 'UTC_TIMESTAMP()' : 'NULL').', version = version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM sco_photos_classe WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function dansLaCorbeille(): array
    {
        return $this->connexion->pdo()->query('SELECT * FROM sco_photos_classe WHERE supprime_le IS NOT NULL ORDER BY supprime_le DESC')->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return list<int> */
    public function expires(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM sco_photos_classe WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * @param list<int> $photos
     *
     * @return array<int, list<array<string, mixed>>> photo => repères, de gauche à droite puis de haut en bas
     */
    public function reperes(array $photos): array
    {
        if ([] === $photos) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM sco_photos_classe_reperes WHERE photo_id IN ('.InscriptionDepot::marques($photos).') ORDER BY photo_id, ROUND(y * 4), x, id');
        $requete->execute($photos);
        $liste = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $liste[(int) $l['photo_id']][] = $l;
        }

        return $liste;
    }

    /** @param array{x: float, y: float, type: ?string, enfant_id: ?int, tiers_id: ?int, prenom: ?string, nom: ?string, role: ?string} $d */
    public function ajouterRepere(int $photo, array $d, bool $demo = false): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO sco_photos_classe_reperes (photo_id, x, y, type, enfant_id, tiers_id, prenom, nom, role, is_demo)
            VALUES (:photo, :x, :y, :type, :enfant_id, :tiers_id, :prenom, :nom, :role, :demo)')->execute(['photo' => $photo, 'demo' => $demo ? 1 : 0] + $d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @param array{x: float, y: float, type: ?string, enfant_id: ?int, tiers_id: ?int, prenom: ?string, nom: ?string, role: ?string} $d */
    public function modifierRepere(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE sco_photos_classe_reperes SET x = :x, y = :y, type = :type, enfant_id = :enfant_id, tiers_id = :tiers_id,
            prenom = :prenom, nom = :nom, role = :role, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + $d);

        return 1 === $requete->rowCount();
    }

    public function retirerRepere(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM sco_photos_classe_reperes WHERE id = :id')->execute(['id' => $id]);
    }
}
