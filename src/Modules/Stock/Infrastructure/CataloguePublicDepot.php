<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;

/**
 * Lectures de la consultation publique (SPECIFICATION.md §18, ADR 0020).
 *
 * Liste blanche : seules les colonnes de COLONNES sortent de la base. Un objet
 * est public s'il appartient à l'association, est disponible (ni réservé, ni
 * prêté, ni en intervention, ni sorti, ni dans la corbeille), a une destination
 * publiée, et si sa famille et sa catégorie sont actives.
 */
final class CataloguePublicDepot
{
    public const PAR_PAGE = 24;

    public const PAR_PAGE_MAX = 100;

    /** `id`, `famille_id`, `categorie_id` et `champs_perso` servent au calcul ; ils ne sont jamais publiés tels quels. */
    private const COLONNES = 'o.id, o.code, o.famille_id, o.categorie_id, o.designation, o.marque, o.modele, o.couleur, o.taille, '
        .'o.prix_vente_envisage, o.champs_perso, f.code AS famille_code, f.libelle AS famille, c.code AS categorie_code, '
        .'c.libelle AS categorie, e.libelle AS etat, d.code AS destination_code, d.libelle AS destination';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /**
     * @param list<string> $destinations codes des destinations publiées
     * @param array<string, string> $filtres famille, categorie, destination, taille (codes, taille exacte)
     *
     * @return array{0: list<array<string, mixed>>, 1: int} lignes de la page, total
     */
    public function liste(array $destinations, array $filtres, int $page, int $parPage): array
    {
        if ([] === $destinations) {
            return [[], 0];
        }
        [$depuis, $parametres] = self::depuis($destinations, $filtres);
        $compte = $this->connexion->pdo()->prepare('SELECT COUNT(*)'.$depuis);
        $compte->execute($parametres);
        $total = (int) $compte->fetchColumn();
        $parPage = max(1, min(self::PAR_PAGE_MAX, $parPage));
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.$depuis
            .' ORDER BY o.date_entree DESC, o.id DESC LIMIT '.$parPage.' OFFSET '.(max(1, $page) - 1) * $parPage);
        $requete->execute($parametres);

        return [array_values(array_filter($requete->fetchAll(), 'is_array')), $total];
    }

    /**
     * @param list<string> $destinations
     *
     * @return ?array<string, mixed>
     */
    public function parCode(array $destinations, string $code): ?array
    {
        if ([] === $destinations) {
            return null;
        }
        [$depuis, $parametres] = self::depuis($destinations, []);
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.$depuis.' AND o.code = :code');
        $requete->execute($parametres + ['code' => $code]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? $ligne : null;
    }

    /** @param list<string> $destinations */
    public function nombre(array $destinations): int
    {
        return $this->liste($destinations, [], 1, 1)[1];
    }

    /**
     * Familles et catégories ayant au moins un objet public, avec leur nombre, pour les filtres.
     *
     * @param list<string> $destinations
     *
     * @return list<array{famille_code: string, famille: string, categorie_code: string, categorie: string, nombre: int}>
     */
    public function categories(array $destinations): array
    {
        if ([] === $destinations) {
            return [];
        }
        [$depuis, $parametres] = self::depuis($destinations, []);
        $requete = $this->connexion->pdo()->prepare('SELECT f.code AS famille_code, f.libelle AS famille, c.code AS categorie_code, c.libelle AS categorie, COUNT(*) AS nombre'
            .$depuis.' GROUP BY f.id, c.id, f.code, f.libelle, c.code, c.libelle, f.ordre, c.ordre ORDER BY f.ordre, f.libelle, c.ordre, c.libelle');
        $requete->execute($parametres);

        return array_map(static fn (array $l): array => [
            'famille_code' => (string) $l['famille_code'], 'famille' => (string) $l['famille'],
            'categorie_code' => (string) $l['categorie_code'], 'categorie' => (string) $l['categorie'], 'nombre' => (int) $l['nombre'],
        ], array_values(array_filter($requete->fetchAll(), 'is_array')));
    }

    /**
     * Tailles présentes parmi les objets publics (filtre « taille »).
     *
     * @param list<string> $destinations
     *
     * @return list<string>
     */
    public function tailles(array $destinations): array
    {
        if ([] === $destinations) {
            return [];
        }
        [$depuis, $parametres] = self::depuis($destinations, []);
        $requete = $this->connexion->pdo()->prepare('SELECT DISTINCT o.taille'.$depuis.' AND o.taille IS NOT NULL AND o.taille <> \'\' ORDER BY o.taille');
        $requete->execute($parametres);

        return array_map('strval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * @param list<string> $destinations
     * @param array<string, string> $filtres
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private static function depuis(array $destinations, array $filtres): array
    {
        $parametres = [];
        $marques = [];
        foreach (array_values($destinations) as $i => $code) {
            $marques[] = ':dest'.$i;
            $parametres['dest'.$i] = $code;
        }
        $sql = ' FROM stock_objets o JOIN stock_familles f ON f.id = o.famille_id JOIN stock_categories c ON c.id = o.categorie_id'
            .' JOIN listes_valeurs d ON d.id = o.destination_id LEFT JOIN listes_valeurs e ON e.id = o.etat_id'
            ." WHERE o.supprime_le IS NULL AND o.detention = 'association' AND o.disponibilite_cache = 'disponible'"
            .' AND f.actif = 1 AND c.actif = 1 AND d.code IN ('.implode(', ', $marques).')';
        foreach (['famille' => 'f.code', 'categorie' => 'c.code', 'destination' => 'd.code', 'taille' => 'o.taille'] as $cle => $colonne) {
            if ('' !== ($filtres[$cle] ?? '')) {
                $sql .= ' AND '.$colonne.' = :f_'.$cle;
                $parametres['f_'.$cle] = $filtres[$cle];
            }
        }

        return [$sql, $parametres];
    }
}
