<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Service;

use Blobora\Core\Domain\Listes\ReferencesListesInterface;
use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Colonnes du Coffre à jouets qui pointent vers `listes_valeurs` (fusion et suppression de valeurs). */
final class ReferencesListesCoffre implements ReferencesListesInterface
{
    /** @var array<string, list<string>> table => colonnes */
    private const COLONNES = [
        'coffre_jouets_jouets' => ['categorie_id', 'etat_id', 'occasion_id', 'sortie_motif_id'],
        'coffre_jouets_prets' => ['etat_retour_id'],
    ];

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function utilisations(int $valeurId): int
    {
        $total = 0;
        foreach ($this->colonnes() as [$table, $colonne]) {
            $requete = $this->connexion->pdo()->prepare("SELECT COUNT(*) FROM {$table} WHERE {$colonne} = :valeur");
            $requete->execute(['valeur' => $valeurId]);
            $total += (int) $requete->fetchColumn();
        }

        return $total;
    }

    public function remplacer(int $ancienne, int $nouvelle): int
    {
        $total = 0;
        foreach ($this->colonnes() as [$table, $colonne]) {
            $requete = $this->connexion->pdo()->prepare("UPDATE {$table} SET {$colonne} = :nouvelle WHERE {$colonne} = :ancienne");
            $requete->execute(['nouvelle' => $nouvelle, 'ancienne' => $ancienne]);
            $total += $requete->rowCount();
        }

        return $total;
    }

    /** @return list<array{0: string, 1: string}> */
    private function colonnes(): array
    {
        $colonnes = [];
        foreach (self::COLONNES as $table => $liste) {
            if ($this->connexion->tableExiste($table)) {
                foreach ($liste as $colonne) {
                    $colonnes[] = [$table, $colonne];
                }
            }
        }

        return $colonnes;
    }
}
