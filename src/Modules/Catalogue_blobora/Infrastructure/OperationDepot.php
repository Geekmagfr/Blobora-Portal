<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/**
 * Table `catalogue_blobora_operations` (catalogue-blobora.md §7) : publications et renouvellements,
 * leur étape et leur état. Aucun secret n'y est écrit.
 *
 * @phpstan-type Operation array{id: int, uuid: string, type: string, etiquette: ?string, sequence: ?int, etape: string,
 *     etat: array<string, mixed>, statut: string, lancee_par: ?int, lancee_le: string, terminee_le: ?string, erreur: ?string}
 */
final class OperationDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @param array<string, mixed> $etat */
    public function creer(string $uuid, string $type, ?string $etiquette, string $etape, array $etat, ?int $lanceePar): void
    {
        $this->connexion->pdo()->prepare(
            'INSERT INTO catalogue_blobora_operations (uuid, type, etiquette, etape, etat, statut, lancee_par, lancee_le) VALUES (?, ?, ?, ?, ?, \'en_cours\', ?, UTC_TIMESTAMP())',
        )->execute([$uuid, $type, $etiquette, $etape, self::json($etat), $lanceePar]);
    }

    /**
     * @param array<string, mixed> $etat
     */
    public function enregistrer(string $uuid, string $etape, array $etat, string $statut = 'en_cours', ?string $erreur = null, ?int $sequence = null): void
    {
        $this->connexion->pdo()->prepare(
            'UPDATE catalogue_blobora_operations SET etape = ?, etat = ?, statut = ?, erreur = ?, sequence = COALESCE(?, sequence), '
            .'terminee_le = IF(? = \'en_cours\', NULL, UTC_TIMESTAMP()), version = version + 1 WHERE uuid = ?',
        )->execute([$etape, self::json($etat), $statut, null === $erreur ? null : mb_substr($erreur, 0, 2000), $sequence, $statut, $uuid]);
    }

    /** @return Operation|null */
    public function parUuid(string $uuid): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM catalogue_blobora_operations WHERE uuid = ?');
        $requete->execute([$uuid]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? self::ligne($ligne) : null;
    }

    /** @return Operation|null opération en cours (une seule à la fois) */
    public function enCours(): ?array
    {
        $ligne = $this->connexion->pdo()->query("SELECT * FROM catalogue_blobora_operations WHERE statut = 'en_cours' ORDER BY id DESC LIMIT 1")->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? self::ligne($ligne) : null;
    }

    /** @return list<Operation> */
    public function dernieres(int $nombre = 10): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM catalogue_blobora_operations ORDER BY id DESC LIMIT ?');
        $requete->bindValue(1, $nombre, \PDO::PARAM_INT);
        $requete->execute();

        return array_values(array_map(self::ligne(...), $requete->fetchAll(\PDO::FETCH_ASSOC)));
    }

    /** @return Operation|null dernier renouvellement lancé par la tâche, réussi ou non */
    public function dernierRenouvellementAutomatique(): ?array
    {
        $ligne = $this->connexion->pdo()->query("SELECT * FROM catalogue_blobora_operations WHERE type = 'renouvellement' AND lancee_par IS NULL ORDER BY id DESC LIMIT 1")->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? self::ligne($ligne) : null;
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return Operation
     */
    private static function ligne(array $ligne): array
    {
        $etat = json_decode((string) $ligne['etat'], true);

        return [
            'id' => (int) $ligne['id'], 'uuid' => (string) $ligne['uuid'], 'type' => (string) $ligne['type'],
            'etiquette' => null === $ligne['etiquette'] ? null : (string) $ligne['etiquette'],
            'sequence' => null === $ligne['sequence'] ? null : (int) $ligne['sequence'],
            'etape' => (string) $ligne['etape'], 'etat' => \is_array($etat) ? $etat : [], 'statut' => (string) $ligne['statut'],
            'lancee_par' => null === $ligne['lancee_par'] ? null : (int) $ligne['lancee_par'],
            'lancee_le' => (string) $ligne['lancee_le'], 'terminee_le' => null === $ligne['terminee_le'] ? null : (string) $ligne['terminee_le'],
            'erreur' => null === $ligne['erreur'] ? null : (string) $ligne['erreur'],
        ];
    }

    /** @param array<string, mixed> $etat */
    private static function json(array $etat): string
    {
        return json_encode($etat, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
