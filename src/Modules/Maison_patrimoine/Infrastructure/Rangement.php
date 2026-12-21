<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Ordre manuel des jalons, des comparaisons et des rubriques du cahier d'un chantier (« Monter », « Descendre »). */
final class Rangement
{
    public const JALONS = 'maison_patrimoine_jalons';

    public const COMPARAISONS = 'maison_patrimoine_comparaisons';

    public const RUBRIQUES = 'maison_patrimoine_rubriques';

    /**
     * Échange l'élément avec son voisin et renumérote ; faux s'il est déjà au bout.
     *
     * @param self::JALONS|self::COMPARAISONS|self::RUBRIQUES $table
     */
    public static function deplacer(Connexion $connexion, string $table, int $chantierId, int $id, int $sens): bool
    {
        $requete = $connexion->pdo()->prepare("SELECT id FROM {$table} WHERE chantier_id = :chantier ORDER BY ordre, id FOR UPDATE");
        $requete->execute(['chantier' => $chantierId]);
        $ids = array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
        $rang = array_search($id, $ids, true);
        $voisin = false === $rang ? -1 : $rang + ($sens < 0 ? -1 : 1);
        if (false === $rang || $voisin < 0 || $voisin >= \count($ids)) {
            return false;
        }
        [$ids[$rang], $ids[$voisin]] = [$ids[$voisin], $ids[$rang]];
        $maj = $connexion->pdo()->prepare("UPDATE {$table} SET ordre = :ordre WHERE id = :id");
        foreach ($ids as $position => $element) {
            $maj->execute(['ordre' => ($position + 1) * 10, 'id' => $element]);
        }

        return true;
    }

    /** @param self::JALONS|self::COMPARAISONS|self::RUBRIQUES $table */
    public static function prochain(Connexion $connexion, string $table, int $chantierId): int
    {
        $requete = $connexion->pdo()->prepare("SELECT COALESCE(MAX(ordre), 0) + 10 FROM {$table} WHERE chantier_id = :chantier");
        $requete->execute(['chantier' => $chantierId]);

        return (int) $requete->fetchColumn();
    }
}
