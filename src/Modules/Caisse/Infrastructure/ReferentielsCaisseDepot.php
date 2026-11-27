<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Caisse\Domain\Caisse;
use PortailAsso\Modules\Caisse\Domain\Nature;

/** Caisses et natures d'encaissement : listes réglables par l'administrateur. */
final class ReferentielsCaisseDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<Caisse> */
    public function caisses(bool $actives = false): array
    {
        $sql = 'SELECT * FROM caisse_caisses'.($actives ? ' WHERE actif = 1' : '').' ORDER BY par_defaut DESC, libelle';

        return array_map(self::hydraterCaisse(...), $this->connexion->pdo()->query($sql)->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function caisse(int $id): ?Caisse
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM caisse_caisses WHERE id = :id');
        $requete->execute(['id' => $id]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydraterCaisse($l) : null;
    }

    public function libelleCaisseExiste(string $libelle, int $saufId = 0): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM caisse_caisses WHERE libelle = :libelle AND id <> :id');
        $requete->execute(['libelle' => $libelle, 'id' => $saufId]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function ajouterCaisse(string $libelle, ?string $compte): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO caisse_caisses (libelle, compte, par_defaut, actif, modifie_le) VALUES (:libelle, :compte, 0, 1, UTC_TIMESTAMP())')
            ->execute(['libelle' => $libelle, 'compte' => $compte]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function modifierCaisse(Caisse $caisse, int $version, string $libelle, ?string $compte, bool $actif): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE caisse_caisses SET libelle = :libelle, compte = :compte, actif = :actif, version = version + 1, modifie_le = UTC_TIMESTAMP() '
            .'WHERE id = :id AND version = :version');
        $requete->execute(['libelle' => $libelle, 'compte' => $compte, 'actif' => $actif ? 1 : 0, 'id' => $caisse->id, 'version' => $version]);

        return 1 === $requete->rowCount();
    }

    public function definirParDefaut(int $id): void
    {
        $this->connexion->pdo()->prepare('UPDATE caisse_caisses SET par_defaut = (id = :id), version = version + IF(par_defaut <> (id = :id2), 1, 0), modifie_le = UTC_TIMESTAMP()')
            ->execute(['id' => $id, 'id2' => $id]);
    }

    /** @return list<Nature> */
    public function natures(bool $actives = false): array
    {
        $sql = 'SELECT * FROM caisse_natures'.($actives ? ' WHERE actif = 1' : '').' ORDER BY ordre, libelle';

        return array_map(self::hydraterNature(...), $this->connexion->pdo()->query($sql)->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function nature(int $id): ?Nature
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM caisse_natures WHERE id = :id');
        $requete->execute(['id' => $id]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydraterNature($l) : null;
    }

    public function natureParCode(string $code): ?Nature
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM caisse_natures WHERE code = :code');
        $requete->execute(['code' => $code]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydraterNature($l) : null;
    }

    public function modifierNature(Nature $nature, int $version, string $libelle, ?string $compte, bool $actif): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE caisse_natures SET libelle = :libelle, compte = :compte, actif = :actif, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['libelle' => $libelle, 'compte' => $compte, 'actif' => $actif ? 1 : 0, 'id' => $nature->id, 'version' => $version]);

        return 1 === $requete->rowCount();
    }

    /** @param array<string, mixed> $l */
    private static function hydraterCaisse(array $l): Caisse
    {
        return new Caisse((int) $l['id'], (string) $l['libelle'], null === $l['compte'] ? null : (string) $l['compte'], 1 === (int) $l['par_defaut'], 1 === (int) $l['actif'], (int) $l['version']);
    }

    /** @param array<string, mixed> $l */
    private static function hydraterNature(array $l): Nature
    {
        return new Nature((int) $l['id'], (string) $l['code'], (string) $l['libelle'], null === $l['compte'] ? null : (string) $l['compte'],
            1 === (int) $l['libre'], 1 === (int) $l['nom_obligatoire'], 1 === (int) $l['systeme'], 1 === (int) $l['actif'], (int) $l['version']);
    }
}
