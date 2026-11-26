<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Messagerie\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;

/** Table `messagerie_diffusions` : quel événement part dans quelle conversation Talk. */
final class DiffusionDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return array<string, array{conversation: string, actif: bool, version: int}> par événement */
    public function toutes(): array
    {
        $diffusions = [];
        foreach ($this->connexion->pdo()->query('SELECT evenement, conversation, actif, version FROM messagerie_diffusions')->fetchAll() as $l) {
            $diffusions[(string) $l['evenement']] = ['conversation' => (string) $l['conversation'], 'actif' => 1 === (int) $l['actif'], 'version' => (int) $l['version']];
        }

        return $diffusions;
    }

    /** @return list<string> conversations abonnées à l'événement */
    public function conversations(string $evenement): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT conversation FROM messagerie_diffusions WHERE evenement = :evenement AND actif = 1');
        $requete->execute(['evenement' => $evenement]);

        return array_map('strval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function enregistrer(string $evenement, string $conversation, bool $actif): void
    {
        $this->connexion->pdo()->prepare(
            'INSERT INTO messagerie_diffusions (evenement, conversation, actif, version, modifie_le) VALUES (:evenement, :conversation, :actif, 1, UTC_TIMESTAMP()) '
            .'ON DUPLICATE KEY UPDATE conversation = VALUES(conversation), actif = VALUES(actif), version = version + 1, modifie_le = UTC_TIMESTAMP()',
        )->execute(['evenement' => $evenement, 'conversation' => $conversation, 'actif' => $actif ? 1 : 0]);
    }

    public function supprimer(string $evenement): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM messagerie_diffusions WHERE evenement = :evenement')->execute(['evenement' => $evenement]);
    }
}
