<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Adherents\Domain\Tarif;

/** Table `adherents_tarifs`. */
final class TarifDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<Tarif> */
    public function tous(bool $actifs = false): array
    {
        $sql = 'SELECT * FROM adherents_tarifs'.($actifs ? ' WHERE actif = 1' : '').' ORDER BY ordre, libelle';

        return array_map(self::hydrater(...), $this->connexion->pdo()->query($sql)->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function parId(int $id): ?Tarif
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM adherents_tarifs WHERE id = :id');
        $requete->execute(['id' => $id]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydrater($l) : null;
    }

    public function libelleExiste(string $libelle, int $saufId = 0): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM adherents_tarifs WHERE libelle = :libelle AND id <> :id');
        $requete->execute(['libelle' => $libelle, 'id' => $saufId]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function ajouter(string $libelle, int $montant): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO adherents_tarifs (libelle, montant_centimes, modifie_le) VALUES (:libelle, :montant, UTC_TIMESTAMP())')
            ->execute(['libelle' => $libelle, 'montant' => $montant]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function modifier(Tarif $tarif, int $version, string $libelle, int $montant, bool $actif): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE adherents_tarifs SET libelle = :libelle, montant_centimes = :montant, actif = :actif, version = version + 1, '
            .'modifie_le = UTC_TIMESTAMP() WHERE id = :id AND version = :version');
        $requete->execute(['libelle' => $libelle, 'montant' => $montant, 'actif' => $actif ? 1 : 0, 'id' => $tarif->id, 'version' => $version]);

        return 1 === $requete->rowCount();
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Tarif
    {
        return new Tarif((int) $l['id'], (string) $l['libelle'], (int) $l['montant_centimes'], 1 === (int) $l['actif'], (int) $l['version']);
    }
}
