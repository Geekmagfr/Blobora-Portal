<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Stock\Domain\Famille;

/** Table `stock_familles`. */
final class FamilleDepot
{
    private const COLONNES = 'id, code, libelle, prefixe_code, prochain_numero, pretable, ordre, actif, version';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<Famille> */
    public function toutes(): array
    {
        $lignes = $this->connexion->pdo()->query('SELECT '.self::COLONNES.' FROM stock_familles ORDER BY ordre, id')->fetchAll();

        return array_map(self::hydrater(...), array_filter($lignes, 'is_array'));
    }

    public function parCode(string $code): ?Famille
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM stock_familles WHERE code = :code');
        $requete->execute(['code' => $code]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function parId(int $id): ?Famille
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM stock_familles WHERE id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function codeExiste(string $code): bool
    {
        return $this->existe('code', $code, 0);
    }

    public function prefixeExiste(string $prefixe, int $saufId = 0): bool
    {
        return $this->existe('prefixe_code', $prefixe, $saufId);
    }

    public function libelleExiste(string $libelle, int $saufId = 0): bool
    {
        return $this->existe('libelle', $libelle, $saufId);
    }

    public function creer(string $code, string $libelle, string $prefixe, bool $pretable): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO stock_familles (code, libelle, prefixe_code, pretable, ordre) SELECT :code, :libelle, :prefixe, :pretable, COALESCE(MAX(ordre), 0) + 10 FROM stock_familles')
            ->execute(['code' => $code, 'libelle' => $libelle, 'prefixe' => $prefixe, 'pretable' => $pretable ? 1 : 0]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Le préfixe n'est changé que tant qu'aucun code n'a été attribué (condition
     * vérifiée dans la requête même, pour qu'une attribution concurrente l'emporte).
     *
     * @return bool false si la version a changé
     */
    public function modifier(int $id, int $version, string $libelle, string $prefixe, bool $pretable): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_familles SET libelle = :libelle, '
            .'prefixe_code = IF(prochain_numero = 1, :prefixe, prefixe_code), pretable = :pretable, version = version + 1 '
            .'WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version, 'libelle' => $libelle, 'prefixe' => $prefixe, 'pretable' => $pretable ? 1 : 0]);

        return 1 === $requete->rowCount();
    }

    /**
     * Attribue le prochain numéro de la famille sous verrou de ligne : à appeler
     * dans la transaction qui crée l'objet, pour que deux créations simultanées
     * n'obtiennent jamais le même code et qu'un échec ne consomme pas de numéro.
     */
    public function reserverNumero(int $id): int
    {
        if (!$this->connexion->pdo()->inTransaction()) {
            throw new \LogicException('reserverNumero() doit être appelé dans une transaction.');
        }
        $requete = $this->connexion->pdo()->prepare('SELECT prochain_numero FROM stock_familles WHERE id = :id FOR UPDATE');
        $requete->execute(['id' => $id]);
        $numero = (int) $requete->fetchColumn();
        $this->connexion->pdo()->prepare('UPDATE stock_familles SET prochain_numero = prochain_numero + 1 WHERE id = :id')->execute(['id' => $id]);

        return $numero;
    }

    public function definirActif(int $id, bool $actif): void
    {
        $this->connexion->pdo()->prepare('UPDATE stock_familles SET actif = :actif, version = version + 1 WHERE id = :id')->execute(['id' => $id, 'actif' => $actif ? 1 : 0]);
    }

    /** @param list<int> $ids */
    public function reordonner(array $ids): void
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE stock_familles SET ordre = :ordre WHERE id = :id');
        foreach (array_values($ids) as $rang => $id) {
            $requete->execute(['ordre' => ($rang + 1) * 10, 'id' => $id]);
        }
    }

    private function existe(string $colonne, string $valeur, int $saufId): bool
    {
        // $colonne vient d'une liste fixe de ce fichier, jamais de la saisie.
        $requete = $this->connexion->pdo()->prepare("SELECT COUNT(*) FROM stock_familles WHERE {$colonne} = :valeur AND id <> :sauf");
        $requete->execute(['valeur' => $valeur, 'sauf' => $saufId]);

        return (int) $requete->fetchColumn() > 0;
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Famille
    {
        return new Famille((int) $l['id'], (string) $l['code'], (string) $l['libelle'], (string) $l['prefixe_code'], (int) $l['prochain_numero'], (bool) $l['pretable'], (int) $l['ordre'], (bool) $l['actif'], (int) $l['version']);
    }
}
