<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Fichier\Fichier;
use Blobora\Core\Domain\Fichier\Photo;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;

/**
 * Photos des fiches (SPECIFICATION.md §16) : table `photos` du noyau, liée à
 * n'importe quelle entité par (entite_type, entite_id). Les modules passent par
 * ce service, jamais par la table. Chaque opération est journalisée sur la fiche
 * (son historique montre l'ajout et le retrait des photos), dans la même
 * transaction que l'écriture.
 *
 * Règles : la première photo devient principale ; il y en a toujours une
 * principale tant qu'il reste des photos ; retirer une photo décrémente
 * `fichiers.nb_references` et efface le fichier quand plus rien ne le référence.
 */
final class PhotoService
{
    private const COLONNES = 'p.id, p.fichier_id, f.uuid, p.entite_type, p.entite_id, p.legende, p.ordre, p.principale';

    public function __construct(
        private readonly Connexion $connexion,
        private readonly FichierService $fichiers,
        private readonly JournalWriter $journal,
    ) {
    }

    public function tailleMaximumMo(): int
    {
        return $this->fichiers->tailleMaximumMo();
    }

    /** @return list<Photo> principale d'abord, puis dans l'ordre */
    public function photos(string $entiteType, int $entiteId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM photos p JOIN fichiers f ON f.id = p.fichier_id '
            .'WHERE p.entite_type = :type AND p.entite_id = :id ORDER BY p.principale DESC, p.ordre, p.id');
        $requete->execute(['type' => $entiteType, 'id' => $entiteId]);

        return array_map(self::hydrater(...), array_filter($requete->fetchAll(), 'is_array'));
    }

    /**
     * UUID de la photo principale de chaque fiche, pour les miniatures des listes.
     *
     * @param list<int> $entiteIds
     *
     * @return array<int, string> entite_id => uuid
     */
    public function principales(string $entiteType, array $entiteIds): array
    {
        if ([] === $entiteIds) {
            return [];
        }
        $marques = implode(', ', array_fill(0, \count($entiteIds), '?'));
        $requete = $this->connexion->pdo()->prepare("SELECT p.entite_id, f.uuid FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.entite_type = ? AND p.principale = 1 AND p.entite_id IN ({$marques})");
        $requete->execute([$entiteType, ...$entiteIds]);
        $principales = [];
        foreach ($requete->fetchAll(\PDO::FETCH_NUM) as [$id, $uuid]) {
            $principales[(int) $id] = (string) $uuid;
        }

        return $principales;
    }

    /**
     * Le fichier est-il la photo d'une entité de l'un de ces types ?
     *
     * @param list<string> $entiteTypes
     */
    public function estPhotoDe(Fichier $fichier, array $entiteTypes): bool
    {
        if ([] === $entiteTypes) {
            return false;
        }
        $marques = implode(', ', array_fill(0, \count($entiteTypes), '?'));
        $requete = $this->connexion->pdo()->prepare("SELECT 1 FROM photos WHERE fichier_id = ? AND entite_type IN ({$marques}) LIMIT 1");
        $requete->execute([$fichier->id, ...$entiteTypes]);

        return false !== $requete->fetchColumn();
    }

    public function photo(int $id): ?Photo
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    /**
     * Téléverse et rattache une photo.
     *
     * @param array<string, mixed> $televersement entrée de $_FILES
     *
     * @throws \Blobora\Core\Domain\Fichier\FichierRefuse
     */
    public function ajouter(string $entiteType, int $entiteId, ?string $entiteCode, array $televersement, Utilisateur $auteur, bool $verifierOrigine = true): Photo
    {
        $moduleId = strstr($entiteType, '.', true) ?: throw new \InvalidArgumentException('Type d’entité sans identifiant de module.');
        $fichier = $this->fichiers->depuisTeleversement($televersement, $auteur, $moduleId, false, $verifierOrigine);
        $id = $this->connexion->transaction(function () use ($fichier, $entiteType, $entiteId, $entiteCode, $auteur): int {
            $pdo = $this->connexion->pdo();
            $existantes = $this->photos($entiteType, $entiteId);
            $ordre = [] === $existantes ? 10 : max(array_map(static fn (Photo $p): int => $p->ordre, $existantes)) + 10;
            $pdo->prepare('INSERT INTO photos (fichier_id, entite_type, entite_id, ordre, principale) VALUES (:fichier, :type, :id, :ordre, :principale)')
                ->execute(['fichier' => $fichier->id, 'type' => $entiteType, 'id' => $entiteId, 'ordre' => $ordre, 'principale' => [] === $existantes ? 1 : 0]);
            $id = (int) $pdo->lastInsertId();
            $this->fichiers->referencer($fichier);
            $this->journal->ecrire($auteur, $entiteType, 'photo_ajoutee', ['entite_id' => $entiteId, 'entite_code' => $entiteCode, 'contexte' => ['photo' => $fichier->uuid]]);

            return $id;
        });

        return $this->photo($id) ?? throw new \LogicException('Photo introuvable après insertion.');
    }

    public function definirPrincipale(Photo $photo, ?string $entiteCode, Utilisateur $auteur): void
    {
        if ($photo->principale) {
            return;
        }
        $this->connexion->transaction(function () use ($photo, $entiteCode, $auteur): void {
            $this->connexion->pdo()->prepare('UPDATE photos SET principale = (id = :id) WHERE entite_type = :type AND entite_id = :entite')
                ->execute(['id' => $photo->id, 'type' => $photo->entiteType, 'entite' => $photo->entiteId]);
            $this->journal->ecrire($auteur, $photo->entiteType, 'photo_principale', ['entite_id' => $photo->entiteId, 'entite_code' => $entiteCode, 'contexte' => ['photo' => $photo->uuid]]);
        });
    }

    /** Échange la photo avec sa voisine dans l'ordre d'affichage (sens -1 ou +1). */
    public function deplacer(Photo $photo, int $sens, ?string $entiteCode, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($photo, $sens, $entiteCode, $auteur): void {
            $ids = array_map(static fn (Photo $p): int => $p->id, $this->photos($photo->entiteType, $photo->entiteId));
            $rang = array_search($photo->id, $ids, true);
            $voisin = false === $rang ? -1 : $rang + ($sens < 0 ? -1 : 1);
            if (false === $rang || $voisin < 0 || $voisin >= \count($ids)) {
                return;
            }
            [$ids[$rang], $ids[$voisin]] = [$ids[$voisin], $ids[$rang]];
            $requete = $this->connexion->pdo()->prepare('UPDATE photos SET ordre = :ordre, principale = :principale WHERE id = :id');
            foreach ($ids as $position => $id) {
                // La première de l'ordre d'affichage est la principale.
                $requete->execute(['ordre' => ($position + 1) * 10, 'principale' => 0 === $position ? 1 : 0, 'id' => $id]);
            }
            $this->journal->ecrire($auteur, $photo->entiteType, 'photo_deplacee', ['entite_id' => $photo->entiteId, 'entite_code' => $entiteCode, 'champ' => 'ordre', 'ancienne' => (string) ($rang + 1), 'nouvelle' => (string) ($voisin + 1), 'contexte' => ['photo' => $photo->uuid]]);
        });
    }

    /** Retire la photo de la fiche ; le fichier est effacé s'il n'est plus référencé nulle part. */
    public function retirer(Photo $photo, ?string $entiteCode, Utilisateur $auteur): void
    {
        $fichier = $this->fichiers->parUuid($photo->uuid);
        $this->connexion->transaction(function () use ($photo, $fichier, $entiteCode, $auteur): void {
            $pdo = $this->connexion->pdo();
            $pdo->prepare('DELETE FROM photos WHERE id = :id')->execute(['id' => $photo->id]);
            if ($photo->principale) {
                $pdo->prepare('UPDATE photos SET principale = 1 WHERE entite_type = :type AND entite_id = :entite ORDER BY ordre, id LIMIT 1')
                    ->execute(['type' => $photo->entiteType, 'entite' => $photo->entiteId]);
            }
            if (null !== $fichier) {
                $this->fichiers->dereferencer($fichier);
            }
            $this->journal->ecrire($auteur, $photo->entiteType, 'photo_retiree', ['entite_id' => $photo->entiteId, 'entite_code' => $entiteCode, 'contexte' => ['photo' => $photo->uuid]]);
        });
        $relu = $this->fichiers->parUuid($photo->uuid);
        if (null !== $relu && 0 === $relu->nbReferences) {
            $this->fichiers->supprimer($relu);
        }
    }

    /**
     * Suppression définitive d'une fiche : retire toutes ses photos et
     * décrémente leurs fichiers, dans la transaction de l'appelant (aucun journal
     * ici : l'appelant journalise la suppression). Passer ensuite le résultat à
     * effacerOrphelins(), une fois la transaction validée.
     *
     * @return list<string> UUID des fichiers concernés
     */
    public function detacherTout(string $entiteType, int $entiteId): array
    {
        $uuids = [];
        foreach ($this->photos($entiteType, $entiteId) as $photo) {
            $fichier = $this->fichiers->parUuid($photo->uuid);
            $this->connexion->pdo()->prepare('DELETE FROM photos WHERE id = :id')->execute(['id' => $photo->id]);
            if (null !== $fichier) {
                $this->fichiers->dereferencer($fichier);
                $uuids[] = $fichier->uuid;
            }
        }

        return $uuids;
    }

    /**
     * Efface du disque les fichiers qui ne sont plus référencés nulle part.
     *
     * @param list<string> $uuids
     */
    public function effacerOrphelins(array $uuids): void
    {
        foreach (array_unique($uuids) as $uuid) {
            $fichier = $this->fichiers->parUuid($uuid);
            if (null !== $fichier && 0 === $fichier->nbReferences) {
                $this->fichiers->supprimer($fichier);
            }
        }
    }

    /**
     * Démonstration : marque `is_demo = 1` les photos de ces fiches (de démo) et leurs fichiers.
     *
     * @param list<int> $ids
     */
    public function marquerDemo(string $entiteType, array $ids): void
    {
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $lot) {
            $marques = implode(', ', array_fill(0, \count($lot), '?'));
            $this->connexion->pdo()->prepare("UPDATE photos SET is_demo = 1 WHERE entite_type = ? AND entite_id IN ({$marques})")->execute([$entiteType, ...$lot]);
        }
        $this->connexion->pdo()->exec('UPDATE fichiers f JOIN photos p ON p.fichier_id = f.id SET f.is_demo = 1 WHERE p.is_demo = 1');
    }

    /**
     * Démonstration : retire les photos marquées ; renvoie les fichiers à effacer
     * après validation de la transaction (effacerOrphelins).
     *
     * @return list<string> uuid des fichiers détachés
     */
    public function detacherDemo(): array
    {
        $uuids = [];
        foreach ($this->connexion->pdo()->query('SELECT p.id, f.uuid FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.is_demo = 1')->fetchAll() as $ligne) {
            $fichier = $this->fichiers->parUuid((string) $ligne['uuid']);
            $this->connexion->pdo()->prepare('DELETE FROM photos WHERE id = :id AND is_demo = 1')->execute(['id' => $ligne['id']]);
            if (null !== $fichier) {
                $this->fichiers->dereferencer($fichier);
                $uuids[] = $fichier->uuid;
            }
        }

        return $uuids;
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Photo
    {
        return new Photo((int) $l['id'], (int) $l['fichier_id'], (string) $l['uuid'], (string) $l['entite_type'], (int) $l['entite_id'], null === $l['legende'] ? null : (string) $l['legende'], (int) $l['ordre'], (bool) $l['principale']);
    }
}
