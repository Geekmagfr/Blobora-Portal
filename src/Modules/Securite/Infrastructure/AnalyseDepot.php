<?php

declare(strict_types=1);

namespace Blobora\Modules\Securite\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Historise les rapports et expose la clé d'idempotence sans écrasement. */
final class AnalyseDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return array<string, mixed>|null */
    public function parCleIdempotence(int $projetId, string $reportId, string $producteur): ?array
    {
        $requete = $this->connexion->pdo()->prepare(
            'SELECT * FROM securite_analyses WHERE projet_id = :projet AND report_id = :rapport AND producteur_nom = :producteur',
        );
        $requete->execute(['projet' => $projetId, 'rapport' => $reportId, 'producteur' => $producteur]);
        $ligne = $requete->fetch();

        return is_array($ligne) ? $ligne : null;
    }

    /** @param list<string> $porteeIncluse
     * @param list<string> $porteeExclue
     */
    public function creer(
        int $projetId,
        string $reportId,
        string $typeRapport,
        string $depot,
        string $reference,
        string $commit,
        ?string $digestArtefact,
        string $producteur,
        string $versionProducteur,
        string $format,
        string $versionFormat,
        \DateTimeImmutable $genereeLe,
        string $digestCorps,
        array $porteeIncluse,
        array $porteeExclue,
        string $completude,
    ): int {
        if (1 !== preg_match('/^(?:[a-f0-9]{40}|[a-f0-9]{64})$/Di', $commit)) {
            throw new \InvalidArgumentException('Empreinte de commit invalide.');
        }
        if (1 !== preg_match('/^[a-f0-9]{64}$/Di', $digestCorps)) {
            throw new \InvalidArgumentException('Le digest du corps doit être un SHA-256 hexadécimal.');
        }
        $requete = $this->connexion->pdo()->prepare(
            'INSERT INTO securite_analyses (projet_id, report_id, type_rapport, depot, reference_git, commit_sha, digest_artefact, '
            .'producteur_nom, producteur_version, format_payload, version_payload, generee_le, digest_corps_sha256, portee_incluse, portee_exclue, completude) '
            .'VALUES (:projet, :rapport, :type, :depot, :reference, :commit, :artefact, :producteur, :version_producteur, :format, :version_format, :generee, :digest, :incluse, :exclue, :completude)',
        );
        $requete->execute([
            'projet' => $projetId,
            'rapport' => $reportId,
            'type' => $typeRapport,
            'depot' => $depot,
            'reference' => $reference,
            'commit' => strtolower($commit),
            'artefact' => $digestArtefact,
            'producteur' => $producteur,
            'version_producteur' => $versionProducteur,
            'format' => $format,
            'version_format' => $versionFormat,
            'generee' => $genereeLe->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'digest' => strtolower($digestCorps),
            'incluse' => self::json($porteeIncluse),
            'exclue' => self::json($porteeExclue),
            'completude' => $completude,
        ]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @param array<array-key, mixed> $valeur */
    private static function json(array $valeur): string
    {
        return json_encode($valeur, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
