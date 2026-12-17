<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Listes\ReferencesListesInterface;
use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Types de travaux des chantiers et catégories des frais fixes : fusion et suppression des valeurs des listes. */
final class ReferencesListesMaison implements ReferencesListesInterface
{
    /** Table => colonne qui référence une valeur de liste. */
    private const COLONNES = ['maison_patrimoine_chantiers' => 'type_id', 'maison_patrimoine_frais' => 'categorie_id'];

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function utilisations(int $valeurId): int
    {
        $total = 0;
        foreach ($this->tables() as $table => $colonne) {
            $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM '.$table.' WHERE '.$colonne.' = :valeur');
            $requete->execute(['valeur' => $valeurId]);
            $total += (int) $requete->fetchColumn();
        }

        return $total;
    }

    public function remplacer(int $ancienne, int $nouvelle): int
    {
        $total = 0;
        foreach ($this->tables() as $table => $colonne) {
            $requete = $this->connexion->pdo()->prepare('UPDATE '.$table.' SET '.$colonne.' = :nouvelle WHERE '.$colonne.' = :ancienne');
            $requete->execute(['nouvelle' => $nouvelle, 'ancienne' => $ancienne]);
            $total += $requete->rowCount();
        }

        return $total;
    }

    /** @return array<string, string> tables présentes (le module peut être à demi migré) */
    private function tables(): array
    {
        return array_filter(self::COLONNES, fn (string $colonne, string $table): bool => $this->connexion->tableExiste($table), ARRAY_FILTER_USE_BOTH);
    }
}
