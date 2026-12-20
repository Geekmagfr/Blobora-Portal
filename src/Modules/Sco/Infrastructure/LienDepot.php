<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Tables `sco_liens`, `sco_liens_niveaux` et `sco_liens_enfants`. La visibilité est appliquée par le service. */
final class LienDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array<string, mixed>> hors corbeille, par ordre puis titre, avec `niveaux` et `enfants` (listes d'identifiants) */
    public function tous(): array
    {
        return $this->completer($this->connexion->pdo()->query('SELECT * FROM sco_liens WHERE supprime_le IS NULL ORDER BY ordre, titre, id')->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** @return array<string, mixed>|null hors corbeille */
    public function parCode(string $code): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM sco_liens WHERE code = :code AND supprime_le IS NULL');
        $requete->execute(['code' => $code]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $this->completer([$ligne])[0] : null;
    }

    /** @return array<string, mixed>|null corbeille comprise */
    public function parId(int $id): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM sco_liens WHERE id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $this->completer([$ligne])[0] : null;
    }

    /**
     * @param array{titre: string, adresse: string, renvoi: ?string, ordre: int} $d
     * @param list<int> $niveaux
     * @param list<int> $enfants
     */
    public function creer(string $code, array $d, array $niveaux, array $enfants, int $auteurId, bool $demo = false): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO sco_liens (code, titre, adresse, renvoi, ordre, cree_par, is_demo) VALUES (:code, :titre, :adresse, :renvoi, :ordre, :auteur, :demo)')
            ->execute(['code' => $code, 'auteur' => $auteurId, 'demo' => $demo ? 1 : 0] + $d);
        $id = (int) $this->connexion->pdo()->lastInsertId();
        $this->portee($id, $niveaux, $enfants);

        return $id;
    }

    /**
     * @param array{titre: string, adresse: string, renvoi: ?string, ordre: int} $d
     * @param list<int> $niveaux
     * @param list<int> $enfants
     *
     * @return bool faux si le lien a changé entre-temps
     */
    public function modifier(int $id, int $version, array $d, array $niveaux, array $enfants): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE sco_liens SET titre = :titre, adresse = :adresse, renvoi = :renvoi, ordre = :ordre, version = version + 1
            WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version] + $d);
        if (1 !== $requete->rowCount()) {
            return false;
        }
        $this->portee($id, $niveaux, $enfants);

        return true;
    }

    public function definirCorbeille(int $id, bool $dedans): void
    {
        $this->connexion->pdo()->prepare('UPDATE sco_liens SET supprime_le = '.($dedans ? 'UTC_TIMESTAMP()' : 'NULL').', version = version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM sco_liens WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function dansLaCorbeille(): array
    {
        return $this->completer($this->connexion->pdo()->query('SELECT * FROM sco_liens WHERE supprime_le IS NOT NULL ORDER BY supprime_le DESC')->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** @return list<int> liens expirés de la corbeille */
    public function expires(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM sco_liens WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Nombre de liens qui visent cet enfant, corbeille comprise. */
    public function nombreDeLEnfant(int $enfantId): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM sco_liens_enfants WHERE enfant_id = :enfant');
        $requete->execute(['enfant' => $enfantId]);

        return (int) $requete->fetchColumn();
    }

    /** Nombre de liens qui visent ce niveau, corbeille comprise. */
    public function nombreDuNiveau(int $niveauId): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM sco_liens_niveaux WHERE niveau_id = :niveau');
        $requete->execute(['niveau' => $niveauId]);

        return (int) $requete->fetchColumn();
    }

    /**
     * @param list<int> $niveaux
     * @param list<int> $enfants
     */
    private function portee(int $id, array $niveaux, array $enfants): void
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('DELETE FROM sco_liens_niveaux WHERE lien_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM sco_liens_enfants WHERE lien_id = :id')->execute(['id' => $id]);
        $niveau = $pdo->prepare('INSERT INTO sco_liens_niveaux (lien_id, niveau_id) VALUES (:id, :niveau)');
        foreach (array_unique($niveaux) as $n) {
            $niveau->execute(['id' => $id, 'niveau' => $n]);
        }
        $enfant = $pdo->prepare('INSERT INTO sco_liens_enfants (lien_id, enfant_id) VALUES (:id, :enfant)');
        foreach (array_unique($enfants) as $e) {
            $enfant->execute(['id' => $id, 'enfant' => $e]);
        }
    }

    /**
     * @param list<array<string, mixed>> $liens
     *
     * @return list<array<string, mixed>>
     */
    private function completer(array $liens): array
    {
        if ([] === $liens) {
            return [];
        }
        $ids = array_map(static fn (array $l): int => (int) $l['id'], $liens);
        $marques = InscriptionDepot::marques($ids);
        $portee = [];
        foreach (['niveaux' => 'SELECT lien_id, niveau_id AS valeur FROM sco_liens_niveaux', 'enfants' => 'SELECT lien_id, enfant_id AS valeur FROM sco_liens_enfants'] as $cle => $sql) {
            $requete = $this->connexion->pdo()->prepare($sql.' WHERE lien_id IN ('.$marques.') ORDER BY valeur');
            $requete->execute($ids);
            foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $portee[(int) $r['lien_id']][$cle][] = (int) $r['valeur'];
            }
        }

        return array_map(static fn (array $l): array => $l + ['niveaux' => $portee[(int) $l['id']]['niveaux'] ?? [], 'enfants' => $portee[(int) $l['id']]['enfants'] ?? []], $liens);
    }
}
