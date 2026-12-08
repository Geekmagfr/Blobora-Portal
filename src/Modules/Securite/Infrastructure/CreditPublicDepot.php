<?php

declare(strict_types=1);

namespace Blobora\Modules\Securite\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Projection éditoriale indépendante des observations SBOM internes. */
final class CreditPublicDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function creer(string $cleComposant, ?string $purl, string $nom, ?string $auteur, ?string $licence, ?string $url, string $usage, int $ordre = 0): int
    {
        $requete = $this->connexion->pdo()->prepare(
            'INSERT INTO securite_credits_publics (cle_composant, purl, nom_public, auteur_public, licence_publique, url_officielle, usage_public, ordre) '
            .'VALUES (:cle, :purl, :nom, :auteur, :licence, :url, :usage, :ordre)',
        );
        $requete->execute(['cle' => $cleComposant, 'purl' => $purl, 'nom' => $nom, 'auteur' => $auteur, 'licence' => $licence, 'url' => $url, 'usage' => $usage, 'ordre' => $ordre]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** La publication exige une identité humaine et une version attendue. */
    public function definirPublication(int $id, bool $publie, int $version, ?int $approuvePar): bool
    {
        if ($publie && (null === $approuvePar || $approuvePar < 1)) {
            throw new \InvalidArgumentException('Une approbation humaine est obligatoire avant publication.');
        }
        $requete = $this->connexion->pdo()->prepare(
            'UPDATE securite_credits_publics SET publie = :publie, approuve_par = :auteur, approuve_le = :date, version = version + 1 '
            .'WHERE id = :id AND version = :version',
        );
        $requete->execute([
            'publie' => $publie ? 1 : 0,
            'auteur' => $publie ? $approuvePar : null,
            'date' => $publie ? gmdate('Y-m-d H:i:s') : null,
            'id' => $id,
            'version' => $version,
        ]);

        return 1 === $requete->rowCount();
    }

    /** @return list<array<string, mixed>> */
    public function publics(): array
    {
        return $this->connexion->pdo()->query(
            'SELECT id, cle_composant, nom_public, auteur_public, licence_publique, url_officielle, usage_public, ordre '
            .'FROM securite_credits_publics WHERE publie = 1 ORDER BY ordre, nom_public',
        )->fetchAll();
    }
}
