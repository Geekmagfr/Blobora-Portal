<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Listes\ReferencesListesInterface;
use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Niveaux, matières et fournitures : fusion et suppression des valeurs des listes. */
final class ReferencesListesSco implements ReferencesListesInterface
{
    /** Table => colonnes qui référencent une valeur de liste. */
    private const COLONNES = [['sco_inscriptions', 'niveau_id'], ['sco_creneaux', 'matiere_id'], ['sco_devoirs', 'matiere_id'], ['sco_fournitures', 'fourniture_id'], ['sco_liens_niveaux', 'niveau_id']];

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function utilisations(int $valeurId): int
    {
        $total = 0;
        foreach ($this->colonnes() as [$table, $colonne]) {
            $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM '.$table.' WHERE '.$colonne.' = :valeur');
            $requete->execute(['valeur' => $valeurId]);
            $total += (int) $requete->fetchColumn();
        }

        return $total;
    }

    public function remplacer(int $ancienne, int $nouvelle): int
    {
        $total = 0;
        foreach ($this->colonnes() as [$table, $colonne]) {
            // sco_liens_niveaux a une clé (lien, niveau) : un lien qui vise déjà la nouvelle valeur garde une seule ligne.
            $requete = $this->connexion->pdo()->prepare('UPDATE IGNORE '.$table.' SET '.$colonne.' = :nouvelle WHERE '.$colonne.' = :ancienne');
            $requete->execute(['nouvelle' => $nouvelle, 'ancienne' => $ancienne]);
            $total += $requete->rowCount();
            if ('sco_liens_niveaux' === $table) {
                $this->connexion->pdo()->prepare('DELETE FROM sco_liens_niveaux WHERE niveau_id = :ancienne')->execute(['ancienne' => $ancienne]);
            }
        }

        return $total;
    }

    /** @return list<array{0: string, 1: string}> tables présentes */
    private function colonnes(): array
    {
        return array_values(array_filter(self::COLONNES, fn (array $c): bool => $this->connexion->tableExiste($c[0])));
    }
}
