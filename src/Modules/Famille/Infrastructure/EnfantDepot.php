<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/**
 * Enfants (`famille_enfants`) et comptes rattachés (`famille_rattachements`).
 * Ceux de la corbeille sont exclus partout, sauf par la corbeille.
 *
 * @phpstan-type LigneEnfant array{id: int, prenom: string, date_naissance: ?string, couleur: string, ordre: int, actif: bool, compte_id: ?int, version: int, is_demo: bool, supprime_le: ?string, rattaches: list<int>}
 */
final class EnfantDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<LigneEnfant> triés par ordre puis prénom (actifs d'abord) */
    public function tous(bool $corbeille = false): array
    {
        $rattaches = [];
        foreach ($this->connexion->pdo()->query('SELECT enfant_id, utilisateur_id FROM famille_rattachements ORDER BY cree_le, utilisateur_id')->fetchAll() as $l) {
            $rattaches[(int) $l['enfant_id']][] = (int) $l['utilisateur_id'];
        }
        $enfants = [];
        foreach ($this->connexion->pdo()->query('SELECT * FROM famille_enfants WHERE supprime_le IS '.($corbeille ? 'NOT ' : '').'NULL ORDER BY actif DESC, ordre, prenom, id')->fetchAll() as $l) {
            $enfants[] = self::hydrater($l, $rattaches[(int) $l['id']] ?? []);
        }

        return $enfants;
    }

    /** @return LigneEnfant|null */
    public function parId(int $id, bool $corbeille = false): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM famille_enfants WHERE id = :id AND supprime_le IS '.($corbeille ? 'NOT ' : '').'NULL');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();
        if (!\is_array($ligne)) {
            return null;
        }

        return self::hydrater($ligne, $this->rattaches($id));
    }

    /** @return list<int> */
    public function rattaches(int $id): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT utilisateur_id FROM famille_rattachements WHERE enfant_id = :id ORDER BY cree_le, utilisateur_id');
        $requete->execute(['id' => $id]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Enfant (hors corbeille) dont ce compte est le compte personnel. */
    public function parCompte(int $utilisateurId): ?int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM famille_enfants WHERE compte_id = :compte AND supprime_le IS NULL');
        $requete->execute(['compte' => $utilisateurId]);
        $id = $requete->fetchColumn();

        return false === $id ? null : (int) $id;
    }

    /** Ce compte est-il déjà le compte d'un enfant (corbeille comprise) autre que celui-ci ? */
    public function compteDejaPris(int $utilisateurId, int $saufEnfant): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM famille_enfants WHERE compte_id = :compte AND id <> :id');
        $requete->execute(['compte' => $utilisateurId, 'id' => $saufEnfant]);

        return (int) $requete->fetchColumn() > 0;
    }

    /** @return list<string> couleurs des enfants actifs */
    public function couleursUtilisees(): array
    {
        return array_map('strval', $this->connexion->pdo()->query('SELECT couleur FROM famille_enfants WHERE supprime_le IS NULL AND actif = 1')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function creer(string $prenom, ?string $naissance, string $couleur, int $ordre, int $creePar): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO famille_enfants (prenom, date_naissance, couleur, ordre, cree_par) VALUES (:prenom, :naissance, :couleur, :ordre, :cree_par)')
            ->execute(['prenom' => $prenom, 'naissance' => $naissance, 'couleur' => $couleur, 'ordre' => $ordre, 'cree_par' => $creePar]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * Crée un enfant repris d'un autre module (ImportEnfantsInterface) : état, corbeille et
     * démonstration recopiés. L'ordre est 0.
     */
    public function importer(string $prenom, ?string $naissance, string $couleur, bool $actif, ?\DateTimeImmutable $corbeille, bool $isDemo, ?int $creePar): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO famille_enfants (prenom, date_naissance, couleur, actif, supprime_le, is_demo, cree_par)
            VALUES (:prenom, :naissance, :couleur, :actif, :corbeille, :demo, :cree_par)')
            ->execute(['prenom' => $prenom, 'naissance' => $naissance, 'couleur' => $couleur, 'actif' => $actif ? 1 : 0,
                'corbeille' => $corbeille?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'), 'demo' => $isDemo ? 1 : 0, 'cree_par' => $creePar]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * Candidats à un rapprochement : enfants hors corbeille de même date de naissance
     * (ou sans date), du plus ancien au plus récent.
     *
     * @return list<array{id: int, prenom: string}>
     */
    public function memeNaissance(?string $naissance): array
    {
        if (null === $naissance) {
            $requete = $this->connexion->pdo()->query('SELECT id, prenom FROM famille_enfants WHERE supprime_le IS NULL AND date_naissance IS NULL ORDER BY id');
        } else {
            $requete = $this->connexion->pdo()->prepare('SELECT id, prenom FROM famille_enfants WHERE supprime_le IS NULL AND date_naissance = :naissance ORDER BY id');
            $requete->execute(['naissance' => $naissance]);
        }

        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'prenom' => (string) $l['prenom']], $requete->fetchAll());
    }

    public function modifier(int $id, int $version, string $prenom, ?string $naissance, string $couleur, int $ordre, bool $actif): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE famille_enfants SET prenom = :prenom, date_naissance = :naissance, couleur = :couleur, ordre = :ordre, actif = :actif, version = version + 1
            WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version, 'prenom' => $prenom, 'naissance' => $naissance, 'couleur' => $couleur, 'ordre' => $ordre, 'actif' => $actif ? 1 : 0]);

        return 1 === $requete->rowCount();
    }

    public function definirCompte(int $id, int $version, ?int $compte): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE famille_enfants SET compte_id = :compte, version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version, 'compte' => $compte]);

        return 1 === $requete->rowCount();
    }

    /**
     * Remplace les comptes rattachés.
     *
     * @param list<int> $comptes
     */
    public function definirRattachements(int $id, array $comptes): void
    {
        $pdo = $this->connexion->pdo();
        $actuels = $this->rattaches($id);
        $retirer = $pdo->prepare('DELETE FROM famille_rattachements WHERE enfant_id = :id AND utilisateur_id = :compte');
        foreach (array_diff($actuels, $comptes) as $compte) {
            $retirer->execute(['id' => $id, 'compte' => $compte]);
        }
        $ajouter = $pdo->prepare('INSERT INTO famille_rattachements (enfant_id, utilisateur_id) VALUES (:id, :compte)');
        foreach (array_diff($comptes, $actuels) as $compte) {
            $ajouter->execute(['id' => $id, 'compte' => $compte]);
        }
    }

    /**
     * Anonymisation d'un compte : retire ses rattachements et son lien de compte d'enfant.
     *
     * @return array{rattachements: list<int>, compte_de: list<int>} enfants concernés
     */
    public function detacherCompte(int $utilisateurId): array
    {
        $pdo = $this->connexion->pdo();
        $requete = $pdo->prepare('SELECT enfant_id FROM famille_rattachements WHERE utilisateur_id = :compte');
        $requete->execute(['compte' => $utilisateurId]);
        $rattachements = array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
        $requete = $pdo->prepare('SELECT id FROM famille_enfants WHERE compte_id = :compte');
        $requete->execute(['compte' => $utilisateurId]);
        $compteDe = array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
        $pdo->prepare('DELETE FROM famille_rattachements WHERE utilisateur_id = :compte')->execute(['compte' => $utilisateurId]);
        $pdo->prepare('UPDATE famille_enfants SET compte_id = NULL, version = version + 1 WHERE compte_id = :compte')->execute(['compte' => $utilisateurId]);

        return ['rattachements' => $rattachements, 'compte_de' => $compteDe];
    }

    /** @return list<int> comptes rattachés ou comptes d'enfant (corbeille comprise) */
    public function comptesLies(): array
    {
        return array_map('intval', $this->connexion->pdo()->query('SELECT utilisateur_id FROM famille_rattachements UNION SELECT compte_id FROM famille_enfants WHERE compte_id IS NOT NULL')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function mettreALaCorbeille(int $id, int $version): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE famille_enfants SET supprime_le = UTC_TIMESTAMP(), version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version]);

        return 1 === $requete->rowCount();
    }

    public function restaurer(int $id): void
    {
        $this->connexion->pdo()->prepare('UPDATE famille_enfants SET supprime_le = NULL, version = version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return list<int> enfants à la corbeille depuis avant cette date */
    public function expirees(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM famille_enfants WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Suppression définitive (les rattachements suivent par la clé étrangère). */
    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM famille_enfants WHERE id = :id AND supprime_le IS NOT NULL')->execute(['id' => $id]);
    }

    /**
     * @param array<string, mixed> $l
     * @param list<int> $rattaches
     *
     * @return LigneEnfant
     */
    private static function hydrater(array $l, array $rattaches): array
    {
        return [
            'id' => (int) $l['id'],
            'prenom' => (string) $l['prenom'],
            'date_naissance' => null !== $l['date_naissance'] ? (string) $l['date_naissance'] : null,
            'couleur' => (string) $l['couleur'],
            'ordre' => (int) $l['ordre'],
            'actif' => 1 === (int) $l['actif'],
            'compte_id' => null !== $l['compte_id'] ? (int) $l['compte_id'] : null,
            'version' => (int) $l['version'],
            'is_demo' => 1 === (int) $l['is_demo'],
            'supprime_le' => null !== $l['supprime_le'] ? (string) $l['supprime_le'] : null,
            'rattaches' => $rattaches,
        ];
    }
}
