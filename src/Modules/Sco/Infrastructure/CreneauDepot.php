<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `sco_creneaux` : semaine type d'une inscription, avec la matière et sa couleur. */
final class CreneauDepot
{
    private const SELECT = 'SELECT c.*, m.libelle AS matiere, m.couleur AS couleur FROM sco_creneaux c JOIN listes_valeurs m ON m.id = c.matiere_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /**
     * @param list<int> $inscriptions
     *
     * @return array<int, list<array<string, mixed>>> inscription => créneaux triés par jour et heure
     */
    public function desInscriptions(array $inscriptions): array
    {
        if ([] === $inscriptions) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE c.inscription_id IN ('.InscriptionDepot::marques($inscriptions).') ORDER BY c.jour, c.debut, c.id');
        $requete->execute($inscriptions);
        $parInscription = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $c) {
            $parInscription[(int) $c['inscription_id']][] = $c;
        }

        return $parInscription;
    }

    /** @return array<string, mixed>|null créneau de cette inscription seulement */
    public function parId(int $id, int $inscriptionId): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE c.id = :id AND c.inscription_id = :inscription');
        $requete->execute(['id' => $id, 'inscription' => $inscriptionId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @param array<string, mixed> $d */
    public function creer(int $inscriptionId, array $d): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO sco_creneaux (inscription_id, jour, debut, fin, matiere_id, salle, enseignant_id, semaine)
            VALUES (:inscription, :jour, :debut, :fin, :matiere_id, :salle, :enseignant_id, :semaine)')->execute(['inscription' => $inscriptionId] + $d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @param array<string, mixed> $d */
    public function modifier(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE sco_creneaux SET jour = :jour, debut = :debut, fin = :fin, matiere_id = :matiere_id, salle = :salle,
            enseignant_id = :enseignant_id, semaine = :semaine, version = version + 1 WHERE id = :id AND version = :version');
        $requete->execute(['id' => $id, 'version' => $version] + $d);

        return 1 === $requete->rowCount();
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM sco_creneaux WHERE id = :id')->execute(['id' => $id]);
    }
}
