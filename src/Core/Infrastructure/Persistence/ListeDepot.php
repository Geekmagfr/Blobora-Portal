<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Persistence;

use Blobora\Core\Domain\Listes\Liste;
use Blobora\Core\Domain\Listes\ValeurListe;

/**
 * Accès aux tables `listes` et `listes_valeurs`. Service du noyau utilisable
 * par les modules pour remplir leurs formulaires (valeursActives).
 */
final class ListeDepot
{
    private const COLONNES_VALEUR = 'id, liste_id, code, libelle, couleur, ordre, actif, systeme, fusionne_dans_id, version, fournie_par_module';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /**
     * @param list<string> $composants
     *
     * @return list<Liste>
     */
    public function listes(array $composants): array
    {
        if ([] === $composants) {
            return [];
        }
        $marques = implode(', ', array_fill(0, \count($composants), '?'));
        $requete = $this->connexion->pdo()->prepare("SELECT id, code, libelle, aide, composant FROM listes WHERE composant IN ({$marques}) ORDER BY composant = 'core', composant, ordre, libelle");
        $requete->execute($composants);

        return array_map(self::hydraterListe(...), array_filter($requete->fetchAll(), 'is_array'));
    }

    public function liste(string $code): ?Liste
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id, code, libelle, aide, composant FROM listes WHERE code = :code');
        $requete->execute(['code' => $code]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydraterListe($ligne) : null;
    }

    /** @return list<ValeurListe> dans l'ordre d'affichage, inactives comprises */
    public function valeurs(int $listeId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES_VALEUR.' FROM listes_valeurs WHERE liste_id = :liste ORDER BY ordre, id');
        $requete->execute(['liste' => $listeId]);

        return array_map(self::hydraterValeur(...), array_filter($requete->fetchAll(), 'is_array'));
    }

    /**
     * Valeurs proposées dans les formulaires d'un module.
     *
     * @return list<ValeurListe>
     */
    public function valeursActives(string $codeListe): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT v.id, v.liste_id, v.code, v.libelle, v.couleur, v.ordre, v.actif, v.systeme, v.fusionne_dans_id, v.version, v.fournie_par_module '
            .'FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = :code AND v.actif = 1 ORDER BY v.ordre, v.id');
        $requete->execute(['code' => $codeListe]);

        return array_map(self::hydraterValeur(...), array_filter($requete->fetchAll(), 'is_array'));
    }

    public function valeur(int $id): ?ValeurListe
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES_VALEUR.' FROM listes_valeurs WHERE id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydraterValeur($ligne) : null;
    }

    /** Valeur d'une liste donnée par son code (ex. « stock.etat », « hors_service »). */
    public function valeurParCode(string $codeListe, string $code): ?ValeurListe
    {
        $requete = $this->connexion->pdo()->prepare('SELECT v.id, v.liste_id, v.code, v.libelle, v.couleur, v.ordre, v.actif, v.systeme, v.fusionne_dans_id, v.version, v.fournie_par_module '
            .'FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = :liste AND v.code = :code');
        $requete->execute(['liste' => $codeListe, 'code' => $code]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydraterValeur($ligne) : null;
    }

    public function codeExiste(int $listeId, string $code): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM listes_valeurs WHERE liste_id = :liste AND code = :code');
        $requete->execute(['liste' => $listeId, 'code' => $code]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function libelleExiste(int $listeId, string $libelle, int $saufId = 0): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM listes_valeurs WHERE liste_id = :liste AND libelle = :libelle AND id <> :sauf AND fusionne_dans_id IS NULL');
        $requete->execute(['liste' => $listeId, 'libelle' => $libelle, 'sauf' => $saufId]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function ajouter(int $listeId, string $code, string $libelle, ?string $couleur): int
    {
        $pdo = $this->connexion->pdo();
        $requete = $pdo->prepare('INSERT INTO listes_valeurs (liste_id, code, libelle, couleur, ordre) '
            .'SELECT :liste, :code, :libelle, :couleur, COALESCE(MAX(ordre), 0) + 10 FROM listes_valeurs WHERE liste_id = :liste2');
        $requete->execute(['liste' => $listeId, 'liste2' => $listeId, 'code' => $code, 'libelle' => $libelle, 'couleur' => $couleur]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Ajoute une valeur fournie par un module (ADR 0055) ; sans effet si le code existe
     * déjà dans la liste (une valeur désactivée ou fusionnée le reste).
     */
    public function ajouterFournieParModule(int $listeId, string $code, string $libelle): void
    {
        $this->connexion->pdo()->prepare('INSERT IGNORE INTO listes_valeurs (liste_id, code, libelle, ordre, systeme, fournie_par_module) '
            .'SELECT :liste, :code, :libelle, COALESCE(MAX(ordre), 0) + 10, 0, 1 FROM listes_valeurs WHERE liste_id = :liste2')
            ->execute(['liste' => $listeId, 'liste2' => $listeId, 'code' => $code, 'libelle' => $libelle]);
    }

    /** @return bool false si la version ne correspond plus (modification concurrente) */
    public function modifier(int $id, int $version, string $libelle, ?string $couleur): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE listes_valeurs SET libelle = :libelle, couleur = :couleur, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'libelle' => $libelle, 'couleur' => $couleur]);

        return 1 === $requete->rowCount();
    }

    public function definirActif(int $id, bool $actif): void
    {
        $this->connexion->pdo()->prepare('UPDATE listes_valeurs SET actif = :actif, version = version + 1 WHERE id = :id')
            ->execute(['id' => $id, 'actif' => $actif ? 1 : 0]);
    }

    /**
     * Renumérote 10, 20, 30… dans l'ordre donné.
     *
     * @param list<int> $ids
     */
    public function reordonner(array $ids): void
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE listes_valeurs SET ordre = :ordre WHERE id = :id');
        foreach (array_values($ids) as $rang => $id) {
            $requete->execute(['ordre' => ($rang + 1) * 10, 'id' => $id]);
        }
    }

    public function marquerFusionnee(int $id, int $cible): void
    {
        $this->connexion->pdo()->prepare('UPDATE listes_valeurs SET actif = 0, fusionne_dans_id = :cible, version = version + 1 WHERE id = :id')
            ->execute(['id' => $id, 'cible' => $cible]);
        // Les valeurs déjà fusionnées dans la source suivent vers la nouvelle cible.
        $this->connexion->pdo()->prepare('UPDATE listes_valeurs SET fusionne_dans_id = :cible WHERE fusionne_dans_id = :id')
            ->execute(['id' => $id, 'cible' => $cible]);
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM listes_valeurs WHERE id = :id AND systeme = 0 AND fournie_par_module = 0')->execute(['id' => $id]);
    }

    /** @param array<string, mixed> $l */
    private static function hydraterListe(array $l): Liste
    {
        return new Liste((int) $l['id'], (string) $l['code'], (string) $l['libelle'], null === $l['aide'] ? null : (string) $l['aide'], (string) $l['composant']);
    }

    /** @param array<string, mixed> $v */
    private static function hydraterValeur(array $v): ValeurListe
    {
        return new ValeurListe(
            (int) $v['id'],
            (int) $v['liste_id'],
            (string) $v['code'],
            (string) $v['libelle'],
            null === $v['couleur'] ? null : (string) $v['couleur'],
            (int) $v['ordre'],
            (bool) $v['actif'],
            (bool) $v['systeme'],
            null === $v['fusionne_dans_id'] ? null : (int) $v['fusionne_dans_id'],
            (int) $v['version'],
            (bool) ($v['fournie_par_module'] ?? false),
        );
    }
}
