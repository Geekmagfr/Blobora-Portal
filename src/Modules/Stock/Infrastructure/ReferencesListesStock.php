<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Domain\Listes\ReferencesListesInterface;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;

/**
 * Colonnes du module Stock qui pointent vers `listes_valeurs`. Chaque phase qui
 * ajoute une telle colonne l'inscrit ici (objets : état, destination, mode
 * d'entrée… en phase 6). Les tables absentes sont ignorées.
 */
final class ReferencesListesStock implements ReferencesListesInterface
{
    /** @var array<string, list<string>> table => colonnes */
    private const COLONNES = [
        'stock_lieux' => ['type_id'],
        'stock_objets' => ['etat_id', 'destination_id', 'mode_entree_id'],
        'stock_mouvements_objets' => ['type_sortie_id'],
        'stock_prets' => ['caution_mode_id'],
        'stock_articles' => ['categorie_id', 'unite_id'],
        'stock_mouvements_articles' => ['type_sortie_id'],
        'stock_prets_lignes' => ['etat_depart_id', 'etat_retour_id'],
        'stock_interventions' => ['type_id', 'priorite_id', 'etat_apres_id'],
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
