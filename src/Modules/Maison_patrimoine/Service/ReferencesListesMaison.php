<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Listes\ReferencesListesInterface;
use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Type de travaux des chantiers : fusion et suppression des valeurs de la liste. */
final class ReferencesListesMaison implements ReferencesListesInterface
{
    private const TABLE = 'maison_patrimoine_chantiers';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function utilisations(int $valeurId): int
    {
        if (!$this->connexion->tableExiste(self::TABLE)) {
            return 0;
        }
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM '.self::TABLE.' WHERE type_id = :valeur');
        $requete->execute(['valeur' => $valeurId]);

        return (int) $requete->fetchColumn();
    }

    public function remplacer(int $ancienne, int $nouvelle): int
    {
        if (!$this->connexion->tableExiste(self::TABLE)) {
            return 0;
        }
        $requete = $this->connexion->pdo()->prepare('UPDATE '.self::TABLE.' SET type_id = :nouvelle WHERE type_id = :ancienne');
        $requete->execute(['nouvelle' => $nouvelle, 'ancienne' => $ancienne]);

        return $requete->rowCount();
    }
}
