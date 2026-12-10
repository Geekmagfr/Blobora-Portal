<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Persistence;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;

/** Accès à la table `utilisateurs`. Requêtes préparées exclusivement. */
final class UtilisateurDepot
{
    private const COLONNES = 'id, identifiant, nom_affiche, email, role, actif, doit_changer_mdp, derniere_connexion_le, anonymise_le, version, is_demo';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function parId(int $id): ?Utilisateur
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM utilisateurs WHERE id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    /**
     * Pour la connexion : l'utilisateur et l'empreinte de son mot de passe.
     *
     * @return array{0: Utilisateur, 1: string}|null
     */
    public function avecEmpreinte(string $identifiant): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.', mot_de_passe_hash FROM utilisateurs WHERE identifiant = :identifiant AND anonymise_le IS NULL');
        $requete->execute(['identifiant' => $identifiant]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? [self::hydrater($ligne), (string) $ligne['mot_de_passe_hash']] : null;
    }

    /**
     * « Mot de passe oublié » (mot-de-passe-oublie.md §3.2) : d'abord un identifiant identique (même
     * règle que la connexion), sinon une adresse de courriel, sans tenir compte des majuscules.
     */
    public function parIdentifiantOuEmail(string $saisie): ?Utilisateur
    {
        $trouve = $this->avecEmpreinte($saisie);
        if (null !== $trouve) {
            return $trouve[0];
        }
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM utilisateurs WHERE LOWER(email) = :email AND anonymise_le IS NULL');
        $requete->execute(['email' => mb_strtolower($saisie)]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function empreinte(int $id): ?string
    {
        $requete = $this->connexion->pdo()->prepare('SELECT mot_de_passe_hash FROM utilisateurs WHERE id = :id');
        $requete->execute(['id' => $id]);
        $hash = $requete->fetchColumn();

        return \is_string($hash) ? $hash : null;
    }

    /** @return list<Utilisateur> comptes actifs d'abord, puis désactivés, puis anonymisés */
    public function tous(): array
    {
        $lignes = $this->connexion->pdo()->query(
            'SELECT '.self::COLONNES.' FROM utilisateurs '
            .'ORDER BY anonymise_le IS NOT NULL, actif DESC, nom_affiche, identifiant',
        )->fetchAll();

        return array_map(self::hydrater(...), array_filter($lignes, 'is_array'));
    }

    public function identifiantExiste(string $identifiant, ?int $saufId = null): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM utilisateurs WHERE identifiant = :identifiant AND id <> :sauf');
        $requete->execute(['identifiant' => $identifiant, 'sauf' => $saufId ?? 0]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function emailExiste(string $email, ?int $saufId = null): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM utilisateurs WHERE email = :email AND id <> :sauf');
        $requete->execute(['email' => $email, 'sauf' => $saufId ?? 0]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function nombreAdministrateursActifs(): int
    {
        return (int) $this->connexion->pdo()->query("SELECT COUNT(*) FROM utilisateurs WHERE role = 'admin' AND actif = 1 AND anonymise_le IS NULL")->fetchColumn();
    }

    public function creer(string $identifiant, string $nomAffiche, ?string $email, Role $role, string $empreinte, bool $doitChanger): int
    {
        $requete = $this->connexion->pdo()->prepare(
            'INSERT INTO utilisateurs (identifiant, nom_affiche, email, role, mot_de_passe_hash, actif, doit_changer_mdp) '
            .'VALUES (:identifiant, :nom, :email, :role, :hash, 1, :changer)',
        );
        $requete->execute([
            'identifiant' => $identifiant,
            'nom' => $nomAffiche,
            'email' => $email,
            'role' => $role->value,
            'hash' => $empreinte,
            'changer' => $doitChanger ? 1 : 0,
        ]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * Modification avec verrouillage optimiste : renvoie false si la version a changé.
     */
    public function modifier(int $id, int $version, string $nomAffiche, ?string $email, Role $role): bool
    {
        $requete = $this->connexion->pdo()->prepare(
            'UPDATE utilisateurs SET nom_affiche = :nom, email = :email, role = :role, version = version + 1 '
            .'WHERE id = :id AND version = :version AND anonymise_le IS NULL',
        );
        $requete->execute(['nom' => $nomAffiche, 'email' => $email, 'role' => $role->value, 'id' => $id, 'version' => $version]);

        return 1 === $requete->rowCount();
    }

    public function definirMotDePasse(int $id, string $empreinte, bool $doitChanger): void
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE utilisateurs SET mot_de_passe_hash = :hash, doit_changer_mdp = :changer, version = version + 1 WHERE id = :id');
        $requete->execute(['hash' => $empreinte, 'changer' => $doitChanger ? 1 : 0, 'id' => $id]);
    }

    /** Rehachage transparent quand l'algorithme par défaut de PHP évolue (sans changer la version). */
    public function remplacerEmpreinte(int $id, string $empreinte): void
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE utilisateurs SET mot_de_passe_hash = :hash WHERE id = :id');
        $requete->execute(['hash' => $empreinte, 'id' => $id]);
    }

    public function definirActif(int $id, bool $actif): void
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE utilisateurs SET actif = :actif, version = version + 1 WHERE id = :id AND anonymise_le IS NULL');
        $requete->execute(['actif' => $actif ? 1 : 0, 'id' => $id]);
    }

    public function noterConnexion(int $id): void
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE utilisateurs SET derniere_connexion_le = UTC_TIMESTAMP() WHERE id = :id');
        $requete->execute(['id' => $id]);
    }

    /**
     * Anonymisation (jamais de DELETE : l'historique reste rattaché au compte).
     * L'empreinte est remplacée par une valeur qu'aucun mot de passe ne vérifie.
     */
    public function anonymiser(int $id): void
    {
        $requete = $this->connexion->pdo()->prepare(
            "UPDATE utilisateurs SET identifiant = CONCAT('anonyme-', id), nom_affiche = CONCAT('Utilisateur supprimé #', id), "
            .'email = NULL, mot_de_passe_hash = :hash, actif = 0, doit_changer_mdp = 0, anonymise_le = UTC_TIMESTAMP(), version = version + 1 '
            .'WHERE id = :id AND anonymise_le IS NULL',
        );
        $requete->execute(['hash' => '!'.bin2hex(random_bytes(32)), 'id' => $id]);
    }

    /** @param array<string, mixed> $ligne */
    private static function hydrater(array $ligne): Utilisateur
    {
        $date = static fn (mixed $v): ?\DateTimeImmutable => \is_string($v) ? new \DateTimeImmutable($v, new \DateTimeZone('UTC')) : null;

        return new Utilisateur(
            (int) $ligne['id'],
            (string) $ligne['identifiant'],
            (string) $ligne['nom_affiche'],
            null === $ligne['email'] ? null : (string) $ligne['email'],
            Role::from((string) $ligne['role']),
            1 === (int) $ligne['actif'],
            1 === (int) $ligne['doit_changer_mdp'],
            $date($ligne['derniere_connexion_le']),
            $date($ligne['anonymise_le']),
            (int) $ligne['version'],
            1 === (int) ($ligne['is_demo'] ?? 0),
        );
    }
}
