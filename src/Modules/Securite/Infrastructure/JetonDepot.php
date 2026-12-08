<?php

declare(strict_types=1);

namespace Blobora\Modules\Securite\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Persiste exclusivement l'empreinte d'un jeton machine, jamais le secret. */
final class JetonDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param list<string> $portees
     * @param list<string>|null $references
     */
    public function creer(int $projetId, string $identifiantPublic, string $empreinteSha256, string $libelle, array $portees, ?array $references = null, ?\DateTimeImmutable $expireLe = null): int
    {
        if (1 !== preg_match('/^[a-f0-9]{64}$/D', $empreinteSha256)) {
            throw new \InvalidArgumentException('Une empreinte SHA-256 hexadécimale est requise ; le secret en clair ne doit jamais être persisté.');
        }
        $requete = $this->connexion->pdo()->prepare(
            'INSERT INTO securite_jetons (projet_id, identifiant_public, empreinte_sha256, libelle, portees, references_autorisees, expire_le) '
            .'VALUES (:projet, :identifiant, :empreinte, :libelle, :portees, :references, :expire)',
        );
        $requete->execute([
            'projet' => $projetId,
            'identifiant' => $identifiantPublic,
            'empreinte' => $empreinteSha256,
            'libelle' => $libelle,
            'portees' => self::json($portees),
            'references' => null === $references ? null : self::json($references),
            'expire' => $expireLe?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function parIdentifiantPublic(string $identifiantPublic): ?array
    {
        $requete = $this->connexion->pdo()->prepare(
            'SELECT id, projet_id, identifiant_public, empreinte_sha256, libelle, portees, references_autorisees, cree_le, expire_le, revoque_le, derniere_utilisation_le '
            .'FROM securite_jetons WHERE identifiant_public = :identifiant',
        );
        $requete->execute(['identifiant' => $identifiantPublic]);
        $ligne = $requete->fetch();

        return is_array($ligne) ? $ligne : null;
    }

    public function revoquer(int $id): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE securite_jetons SET revoque_le = UTC_TIMESTAMP() WHERE id = :id AND revoque_le IS NULL');
        $requete->execute(['id' => $id]);

        return 1 === $requete->rowCount();
    }

    public function marquerUtilise(int $id): void
    {
        $this->connexion->pdo()->prepare('UPDATE securite_jetons SET derniere_utilisation_le = UTC_TIMESTAMP() WHERE id = :id')->execute(['id' => $id]);
    }

    /** @param array<array-key, mixed> $valeur */
    private static function json(array $valeur): string
    {
        return json_encode($valeur, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
