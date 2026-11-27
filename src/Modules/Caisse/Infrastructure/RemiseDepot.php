<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Caisse\Domain\Remise;

/** Table `caisse_remises`, en ajout seul (ADR 0030). */
final class RemiseDepot
{
    private const SELECT = 'SELECT r.*, c.libelle AS caisse_libelle, u.nom_affiche AS cree_par_nom FROM caisse_remises r '
        .'JOIN caisse_caisses c ON c.id = r.caisse_id JOIN utilisateurs u ON u.id = r.cree_par';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function inserer(string $numero, \DateTimeImmutable $date, int $caisseId, ?string $reference, int $auteur): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO caisse_remises (numero, date, caisse_id, reference, cree_par, cree_le) '
            .'VALUES (:numero, :date, :caisse, :reference, :auteur, UTC_TIMESTAMP())')
            ->execute(['numero' => $numero, 'date' => $date->format('Y-m-d'), 'caisse' => $caisseId, 'reference' => $reference, 'auteur' => $auteur]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function fixerTotaux(int $id, int $especes, int $cheques): void
    {
        $this->connexion->pdo()->prepare('UPDATE caisse_remises SET especes_centimes = :especes, cheques_centimes = :cheques WHERE id = :id')
            ->execute(['especes' => $especes, 'cheques' => $cheques, 'id' => $id]);
    }

    public function parId(int $id): ?Remise
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE r.id = :id');
        $requete->execute(['id' => $id]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydrater($l) : null;
    }

    public function parNumero(string $numero): ?Remise
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE r.numero = :numero');
        $requete->execute(['numero' => $numero]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydrater($l) : null;
    }

    public function verrouiller(int $id): void
    {
        $this->connexion->pdo()->prepare('SELECT id FROM caisse_remises WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
    }

    public function annuler(int $id, string $motif, int $auteur): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE caisse_remises SET annule_le = UTC_TIMESTAMP(), annule_par = :auteur, motif_annulation = :motif WHERE id = :id AND annule_le IS NULL');
        $requete->execute(['auteur' => $auteur, 'motif' => $motif, 'id' => $id]);

        return 1 === $requete->rowCount();
    }

    /** @return list<Remise> */
    public function recentes(int $limite = 100): array
    {
        $requete = $this->connexion->pdo()->query(self::SELECT.' ORDER BY r.date DESC, r.id DESC LIMIT '.max(1, $limite));

        return array_map(self::hydrater(...), $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * @return \Generator<Remise> remises dont la date ou l'annulation tombe dans la période
     */
    public function pourExport(?string $du, ?string $au): \Generator
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE (r.date BETWEEN :du AND :au) OR (r.annule_le IS NOT NULL AND DATE(r.annule_le) BETWEEN :du2 AND :au2) ORDER BY r.date, r.id');
        $du ??= '1970-01-01';
        $au ??= '9999-12-31';
        $requete->execute(['du' => $du, 'au' => $au, 'du2' => $du, 'au2' => $au]);
        while (\is_array($l = $requete->fetch(\PDO::FETCH_ASSOC))) {
            yield self::hydrater($l);
        }
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): Remise
    {
        $utc = new \DateTimeZone('UTC');
        $local = new \DateTimeZone(date_default_timezone_get());

        return new Remise((int) $l['id'], (string) $l['numero'], new \DateTimeImmutable((string) $l['date']), (int) $l['caisse_id'], (string) $l['caisse_libelle'],
            null === $l['reference'] ? null : (string) $l['reference'], (int) $l['especes_centimes'], (int) $l['cheques_centimes'], (string) $l['cree_par_nom'],
            (new \DateTimeImmutable((string) $l['cree_le'], $utc))->setTimezone($local),
            null === $l['annule_le'] ? null : (new \DateTimeImmutable((string) $l['annule_le'], $utc))->setTimezone($local),
            null === $l['motif_annulation'] ? null : (string) $l['motif_annulation']);
    }
}
