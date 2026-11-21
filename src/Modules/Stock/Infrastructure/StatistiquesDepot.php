<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;

/**
 * Agrégats des statistiques simples (SPECIFICATION.md §20), mois par mois pour
 * une année. Les fiches dans la corbeille sont exclues ; une sortie annulée ne
 * compte pas (l'objet n'a plus de `sortie_id`).
 */
final class StatistiquesDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<int> années ayant au moins une entrée, une sortie ou un prêt, plus l'année en cours */
    public function annees(int $courante): array
    {
        $annees = array_map('intval', $this->connexion->pdo()->query('SELECT DISTINCT YEAR(date_entree) FROM stock_objets WHERE supprime_le IS NULL
            UNION SELECT DISTINCT YEAR(date_debut) FROM stock_prets')->fetchAll(\PDO::FETCH_COLUMN));
        $annees[] = $courante;
        $annees = array_values(array_unique(array_filter($annees, static fn (int $a): bool => $a > 1900)));
        rsort($annees);

        return $annees;
    }

    /** @return array<int, int> mois => objets entrés */
    public function entrees(int $annee): array
    {
        return $this->parMois('SELECT MONTH(date_entree) AS mois, COUNT(*) AS n FROM stock_objets WHERE supprime_le IS NULL AND YEAR(date_entree) = :annee GROUP BY mois', $annee);
    }

    /**
     * @return array<int, array{types: array<string, int>, centimes: int}> mois => sorties par type, montant des ventes en centimes
     */
    public function sorties(int $annee): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT MONTH(m.date_effet) AS mois, v.code, COUNT(*) AS n, SUM(IF(v.code = \'vendu\', COALESCE(m.prix, 0), 0)) AS montant
            FROM stock_objets o JOIN stock_mouvements_objets m ON m.id = o.sortie_id JOIN listes_valeurs v ON v.id = m.type_sortie_id
            WHERE o.supprime_le IS NULL AND YEAR(m.date_effet) = :annee GROUP BY mois, v.code');
        $requete->execute(['annee' => $annee]);
        $resultat = [];
        foreach ($requete->fetchAll() as $l) {
            $mois = (int) $l['mois'];
            $resultat[$mois] ??= ['types' => [], 'centimes' => 0];
            $resultat[$mois]['types'][(string) $l['code']] = (int) $l['n'];
            $resultat[$mois]['centimes'] += (int) round(100 * (float) $l['montant']);
        }

        return $resultat;
    }

    /** @return array<int, int> mois => prêts commencés (hors annulés) */
    public function prets(int $annee): array
    {
        return $this->parMois('SELECT MONTH(date_debut) AS mois, COUNT(*) AS n FROM stock_prets WHERE statut <> \'annule\' AND YEAR(date_debut) = :annee GROUP BY mois', $annee);
    }

    /** @return array<int, int> mois => interventions terminées */
    public function interventions(int $annee): array
    {
        return $this->parMois('SELECT MONTH(date_realisation) AS mois, COUNT(*) AS n FROM stock_interventions WHERE statut = \'terminee\' AND YEAR(date_realisation) = :annee GROUP BY mois', $annee);
    }

    /** @return array<int, int> mois => lignes de pièces consommées par les interventions */
    public function consommations(int $annee): array
    {
        return $this->parMois('SELECT MONTH(date) AS mois, COUNT(*) AS n FROM stock_mouvements_articles WHERE type = \'consommation\' AND YEAR(date) = :annee GROUP BY mois', $annee);
    }

    /**
     * Pièces les plus consommées de l'année.
     *
     * @return list<array{code: string, designation: string, quantite: string, unite: string}>
     */
    public function piecesConsommees(int $annee, int $limite = 10): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT a.code, a.designation, -SUM(m.quantite) AS quantite, u.libelle AS unite
            FROM stock_mouvements_articles m JOIN stock_articles a ON a.id = m.article_id JOIN listes_valeurs u ON u.id = a.unite_id
            WHERE m.type = \'consommation\' AND YEAR(m.date) = :annee GROUP BY a.id, a.code, a.designation, u.libelle ORDER BY quantite DESC, a.code LIMIT '.max(1, $limite));
        $requete->execute(['annee' => $annee]);

        return array_map(static fn (array $l): array => [
            'code' => (string) $l['code'], 'designation' => (string) $l['designation'],
            'quantite' => number_format((float) $l['quantite'], 2, '.', ''), 'unite' => (string) $l['unite'],
        ], array_values(array_filter($requete->fetchAll(), 'is_array')));
    }

    /** @return array<int, int> */
    private function parMois(string $sql, int $annee): array
    {
        $requete = $this->connexion->pdo()->prepare($sql);
        $requete->execute(['annee' => $annee]);
        $resultat = [];
        foreach ($requete->fetchAll() as $l) {
            $resultat[(int) $l['mois']] = (int) $l['n'];
        }

        return $resultat;
    }
}
