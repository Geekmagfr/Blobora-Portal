<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Identite;

use Blobora\Core\Domain\Identite\Application;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `applications_connectees` (DATABASE.md, migrations core/0010, core/0023). */
final class ApplicationDepot
{
    // « * » : les colonnes profil et module_origine (core/0023) peuvent manquer tant que la migration
    // n'est pas passée ; sans elles, chaque application garde le profil par défaut.
    private const COLONNES = '*';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<Application> */
    public function toutes(): array
    {
        $lignes = $this->connexion->pdo()->query('SELECT '.self::COLONNES.' FROM applications_connectees ORDER BY active DESC, nom')->fetchAll();

        return array_map(self::hydrater(...), array_values(array_filter($lignes, 'is_array')));
    }

    public function parId(int $id): ?Application
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM applications_connectees WHERE id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function parClientId(string $clientId): ?Application
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM applications_connectees WHERE client_id = :client');
        $requete->execute(['client' => $clientId]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function empreinteSecret(string $clientId): ?string
    {
        $requete = $this->connexion->pdo()->prepare('SELECT secret_hash FROM applications_connectees WHERE client_id = :client');
        $requete->execute(['client' => $clientId]);
        $valeur = $requete->fetchColumn();

        return \is_string($valeur) ? $valeur : null;
    }

    /**
     * @param list<string> $adresses
     * @param ?array{profil: string, module: string} $origine profil et module d'origine (ADR 0049)
     */
    public function creer(string $nom, string $clientId, string $empreinte, array $adresses, Role $role, ?string $deconnexion = null, ?array $origine = null): int
    {
        $colonnes = 'nom, client_id, secret_hash, adresses_retour, adresse_deconnexion, role_minimal, active, version, cree_le, modifie_le';
        $valeurs = ':nom, :client, :secret, :adresses, :deconnexion, :role, 1, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP()';
        $parametres = [
            'deconnexion' => $deconnexion,
            'nom' => $nom,
            'client' => $clientId,
            'secret' => $empreinte,
            'adresses' => json_encode($adresses, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'role' => $role->value,
        ];
        if (null !== $origine) {
            $colonnes .= ', profil, module_origine';
            $valeurs .= ', :profil, :module';
            $parametres += ['profil' => $origine['profil'], 'module' => $origine['module']];
        }
        $this->connexion->pdo()->prepare('INSERT INTO applications_connectees ('.$colonnes.') VALUES ('.$valeurs.')')->execute($parametres);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /**
     * @param list<string> $adresses
     *
     * @return bool false en cas de conflit de version (verrouillage optimiste)
     */
    public function modifier(int $id, int $version, string $nom, array $adresses, Role $role, bool $active, ?string $deconnexion = null): bool
    {
        $requete = $this->connexion->pdo()->prepare(
            'UPDATE applications_connectees SET nom = :nom, adresses_retour = :adresses, adresse_deconnexion = :deconnexion, role_minimal = :role, active = :active, '
            .'version = version + 1, modifie_le = UTC_TIMESTAMP() WHERE id = :id AND version = :version',
        );
        $requete->execute([
            'id' => $id,
            'version' => $version,
            'nom' => $nom,
            'adresses' => json_encode($adresses, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'role' => $role->value,
            'active' => $active ? 1 : 0,
            'deconnexion' => $deconnexion,
        ]);

        return 1 === $requete->rowCount();
    }

    /**
     * Suppression définitive, seulement d'une application suspendue ; ses codes,
     * jetons et comptes connectés partent avec elle (ON DELETE CASCADE).
     */
    public function supprimer(int $id): bool
    {
        $requete = $this->connexion->pdo()->prepare('DELETE FROM applications_connectees WHERE id = :id AND active = 0');
        $requete->execute(['id' => $id]);

        return 1 === $requete->rowCount();
    }

    public function nombreComptes(int $id): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM applications_comptes WHERE application_id = :id');
        $requete->execute(['id' => $id]);

        return (int) $requete->fetchColumn();
    }

    public function remplacerSecret(int $id, string $empreinte): void
    {
        $this->connexion->pdo()->prepare('UPDATE applications_connectees SET secret_hash = :secret, version = version + 1, modifie_le = UTC_TIMESTAMP() WHERE id = :id')
            ->execute(['id' => $id, 'secret' => $empreinte]);
    }

    /** @param array<string, mixed> $ligne */
    private static function hydrater(array $ligne): Application
    {
        $adresses = json_decode((string) $ligne['adresses_retour'], true);

        return new Application(
            id: (int) $ligne['id'],
            nom: (string) $ligne['nom'],
            clientId: (string) $ligne['client_id'],
            adressesRetour: \is_array($adresses) ? array_values(array_map('strval', $adresses)) : [],
            roleMinimal: Role::tryFrom((string) $ligne['role_minimal']) ?? Role::Admin,
            active: 1 === (int) $ligne['active'],
            version: (int) $ligne['version'],
            creeLe: new \DateTimeImmutable((string) $ligne['cree_le'], new \DateTimeZone('UTC')),
            adresseDeconnexion: null !== $ligne['adresse_deconnexion'] ? (string) $ligne['adresse_deconnexion'] : null,
            profil: isset($ligne['profil']) ? (string) $ligne['profil'] : null,
            moduleOrigine: isset($ligne['module_origine']) ? (string) $ligne['module_origine'] : null,
        );
    }
}
