<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;

/** Table `caisse_envois` : une ligne par écriture à transmettre à la comptabilité. */
final class EnvoiDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** Vrai si la pièce est nouvelle (sinon elle est déjà planifiée ou envoyée). */
    public function planifier(string $piece, string $sourceType, int $sourceId, \DateTimeImmutable $date): bool
    {
        $requete = $this->connexion->pdo()->prepare('INSERT IGNORE INTO caisse_envois (piece, source_type, source_id, date_ecriture, statut, emis_le) '
            ."VALUES (:piece, :type, :id, :date, 'attente', UTC_TIMESTAMP())");
        $requete->execute(['piece' => $piece, 'type' => $sourceType, 'id' => $sourceId, 'date' => $date->format('Y-m-d')]);

        return 1 === $requete->rowCount();
    }

    /** @return array{piece: string, source_type: string, source_id: int, statut: string}|null */
    public function parPiece(string $piece): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT piece, source_type, source_id, statut FROM caisse_envois WHERE piece = :piece');
        $requete->execute(['piece' => $piece]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? ['piece' => (string) $l['piece'], 'source_type' => (string) $l['source_type'], 'source_id' => (int) $l['source_id'], 'statut' => (string) $l['statut']] : null;
    }

    public function marquerEnvoye(string $piece, ?int $externe): void
    {
        $this->connexion->pdo()->prepare("UPDATE caisse_envois SET statut = 'envoye', tentatives = tentatives + 1, externe_id = :externe, derniere_erreur = NULL, envoye_le = UTC_TIMESTAMP() WHERE piece = :piece")
            ->execute(['externe' => $externe, 'piece' => $piece]);
    }

    public function marquerErreur(string $piece, string $erreur): void
    {
        $this->connexion->pdo()->prepare("UPDATE caisse_envois SET statut = 'erreur', tentatives = tentatives + 1, derniere_erreur = :erreur WHERE piece = :piece AND statut <> 'envoye'")
            ->execute(['erreur' => mb_substr($erreur, 0, 255), 'piece' => $piece]);
    }

    /** Remet en file (« Renvoyer ») ; vrai si la pièce n'était pas déjà envoyée. */
    public function reemettre(string $piece): bool
    {
        $requete = $this->connexion->pdo()->prepare("UPDATE caisse_envois SET statut = 'attente', emis_le = UTC_TIMESTAMP() WHERE piece = :piece AND statut <> 'envoye'");
        $requete->execute(['piece' => $piece]);

        return 1 === $requete->rowCount();
    }

    /** @return list<string> pièces non envoyées dont la dernière émission date de plus d'une heure (boîte d'envoi abandonnée) */
    public function aReemettre(): array
    {
        return array_map('strval', $this->connexion->pdo()->query("SELECT piece FROM caisse_envois WHERE statut <> 'envoye' AND emis_le < UTC_TIMESTAMP() - INTERVAL 1 HOUR ORDER BY id LIMIT 200")
            ->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @return array{attente: int, envoye: int, erreur: int} */
    public function compteurs(): array
    {
        $compteurs = ['attente' => 0, 'envoye' => 0, 'erreur' => 0];
        foreach ($this->connexion->pdo()->query('SELECT statut, COUNT(*) FROM caisse_envois GROUP BY statut')->fetchAll(\PDO::FETCH_NUM) as $l) {
            $compteurs[(string) $l[0]] = (int) $l[1];
        }

        return $compteurs;
    }

    /** @return list<array{piece: string, date: string, statut: string, tentatives: int, erreur: ?string, externe_id: ?int, envoye_le: ?string}> */
    public function recents(int $limite = 30): array
    {
        $requete = $this->connexion->pdo()->query('SELECT piece, date_ecriture, statut, tentatives, derniere_erreur, externe_id, envoye_le FROM caisse_envois '
            ."ORDER BY statut = 'envoye', id DESC LIMIT ".max(1, $limite));

        return array_map(static fn (array $l): array => ['piece' => (string) $l['piece'], 'date' => (string) $l['date_ecriture'], 'statut' => (string) $l['statut'],
            'tentatives' => (int) $l['tentatives'], 'erreur' => null === $l['derniere_erreur'] ? null : (string) $l['derniere_erreur'],
            'externe_id' => null === $l['externe_id'] ? null : (int) $l['externe_id'], 'envoye_le' => null === $l['envoye_le'] ? null : (string) $l['envoye_le']],
            $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** @return list<array{piece: string, statut: string, erreur: ?string}> envois d'une pièce source (fiche d'un encaissement) */
    public function deSource(string $sourceType, int $sourceId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT piece, statut, derniere_erreur FROM caisse_envois WHERE source_type = :t AND source_id = :id ORDER BY id');
        $requete->execute(['t' => $sourceType, 'id' => $sourceId]);

        return array_map(static fn (array $l): array => ['piece' => (string) $l['piece'], 'statut' => (string) $l['statut'], 'erreur' => null === $l['derniere_erreur'] ? null : (string) $l['derniere_erreur']],
            $requete->fetchAll(\PDO::FETCH_ASSOC));
    }
}
