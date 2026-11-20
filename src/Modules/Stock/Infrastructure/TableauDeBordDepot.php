<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;

/** Lectures agrégées pour les widgets du tableau de bord (hors corbeille). */
final class TableauDeBordDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /**
     * Nombre d'objets par famille active et par disponibilité (objets sortis exclus).
     *
     * @return list<array{code: string, libelle: string, total: int, par_disponibilite: array<string, int>}>
     */
    public function disponibilitesParFamille(): array
    {
        $familles = [];
        foreach ($this->connexion->pdo()->query('SELECT code, libelle FROM stock_familles WHERE actif = 1 ORDER BY ordre, id')->fetchAll(\PDO::FETCH_KEY_PAIR) as $code => $libelle) {
            $familles[(string) $code] = ['code' => (string) $code, 'libelle' => (string) $libelle, 'total' => 0, 'par_disponibilite' => []];
        }
        $lignes = $this->connexion->pdo()->query('SELECT f.code, o.disponibilite_cache, COUNT(*) FROM stock_objets o JOIN stock_familles f ON f.id = o.famille_id '
            ."WHERE o.supprime_le IS NULL AND o.disponibilite_cache NOT IN ('sorti', 'corbeille') GROUP BY f.code, o.disponibilite_cache")->fetchAll(\PDO::FETCH_NUM);
        foreach ($lignes as [$famille, $disponibilite, $nombre]) {
            if (isset($familles[$famille])) {
                $familles[$famille]['par_disponibilite'][(string) $disponibilite] = (int) $nombre;
                $familles[$famille]['total'] += (int) $nombre;
            }
        }

        return array_values($familles);
    }

    /** @return list<array<string, mixed>> */
    public function dernieresEntrees(int $nombre): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT o.code, o.designation, o.date_entree, l.nom AS lieu FROM stock_objets o JOIN stock_lieux l ON l.id = o.lieu_id '
            .'WHERE o.supprime_le IS NULL ORDER BY o.cree_le DESC, o.id DESC LIMIT :n');
        $requete->bindValue('n', $nombre, \PDO::PARAM_INT);
        $requete->execute();

        return array_values(array_filter($requete->fetchAll(), 'is_array'));
    }

    /** @return list<array<string, mixed>> */
    public function derniersDeplacements(int $nombre): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT m.date, o.code, o.designation, la.nom AS lieu_avant, lp.nom AS lieu_apres FROM stock_mouvements_objets m '
            .'JOIN stock_objets o ON o.id = m.objet_id LEFT JOIN stock_lieux la ON la.id = m.lieu_avant_id LEFT JOIN stock_lieux lp ON lp.id = m.lieu_apres_id '
            ."WHERE m.type = 'changement_lieu' AND o.supprime_le IS NULL ORDER BY m.date DESC, m.id DESC LIMIT :n");
        $requete->bindValue('n', $nombre, \PDO::PARAM_INT);
        $requete->execute();

        return array_values(array_filter($requete->fetchAll(), 'is_array'));
    }
}
