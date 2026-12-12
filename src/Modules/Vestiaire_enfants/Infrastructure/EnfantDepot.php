<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/**
 * Anciens enfants du Vestiaire (`vestiaire_enfants_enfants`) et leurs foyers, lus jusqu'à
 * leur reprise dans le référentiel commun (VDE-03) : lecture avant la bascule, puis
 * reprise, contrôle et vidage. Plus aucune création ni modification.
 *
 * @phpstan-type AncienEnfant array{id: int, famille_enfant_id: ?int, prenom: string, date_naissance: ?string, actif: bool, is_demo: bool, supprime_le: ?string, foyers: list<int>}
 */
final class EnfantDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array{id: int, prenom: string, date_naissance: ?string, actif: bool}> hors corbeille, actifs d'abord puis par prénom */
    public function tous(): array
    {
        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'prenom' => (string) $l['prenom'],
            'date_naissance' => null !== $l['date_naissance'] ? (string) $l['date_naissance'] : null, 'actif' => 1 === (int) $l['actif']],
            $this->connexion->pdo()->query('SELECT id, prenom, date_naissance, actif FROM vestiaire_enfants_enfants WHERE supprime_le IS NULL ORDER BY actif DESC, prenom, id')->fetchAll());
    }

    /** @return list<AncienEnfant> enfants pas encore repris, corbeille comprise */
    public function aReprendre(): array
    {
        $foyers = [];
        foreach ($this->connexion->pdo()->query('SELECT enfant_id, utilisateur_id FROM vestiaire_enfants_enfants_foyers ORDER BY utilisateur_id')->fetchAll() as $l) {
            $foyers[(int) $l['enfant_id']][] = (int) $l['utilisateur_id'];
        }

        return array_map(static fn (array $l): array => [
            'id' => (int) $l['id'], 'famille_enfant_id' => null, 'prenom' => (string) $l['prenom'],
            'date_naissance' => null !== $l['date_naissance'] ? (string) $l['date_naissance'] : null, 'actif' => 1 === (int) $l['actif'],
            'is_demo' => 1 === (int) $l['is_demo'], 'supprime_le' => null !== $l['supprime_le'] ? (string) $l['supprime_le'] : null,
            'foyers' => $foyers[(int) $l['id']] ?? [],
        ], $this->connexion->pdo()->query('SELECT * FROM vestiaire_enfants_enfants WHERE famille_enfant_id IS NULL ORDER BY id')->fetchAll());
    }

    /** @return array{total: int, repris: int} */
    public function nombres(): array
    {
        $l = $this->connexion->pdo()->query('SELECT COUNT(*) AS total, COUNT(famille_enfant_id) AS repris FROM vestiaire_enfants_enfants')->fetch();

        return ['total' => (int) ($l['total'] ?? 0), 'repris' => (int) ($l['repris'] ?? 0)];
    }

    /**
     * Verrou de la reprise, commun à la tâche, à l'écran et à la commande (verrou nommé
     * de la base, sans attente) : deux reprises ne tournent jamais en même temps.
     */
    public function verrouillerReprise(): bool
    {
        return 1 === (int) $this->connexion->pdo()->query("SELECT GET_LOCK('vestiaire_enfants.reprise', 0)")->fetchColumn();
    }

    public function libererReprise(): void
    {
        $this->connexion->pdo()->query("SELECT RELEASE_LOCK('vestiaire_enfants.reprise')")->fetchColumn();
    }

    /** Dans la transaction de reprise : verrouille la ligne et dit si l'enfant attend encore sa reprise. */
    public function verrouillerAReprendre(int $id): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT famille_enfant_id FROM vestiaire_enfants_enfants WHERE id = :id FOR UPDATE');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) && null === $ligne['famille_enfant_id'];
    }

    /**
     * Note l'enfant repris et fait pointer ses vêtements vers l'enfant du référentiel ; rend
     * le nombre de vêtements. Refuse (LogicException, transaction annulée) un enfant déjà repris.
     */
    public function noterReprise(int $id, int $familleId): int
    {
        $pdo = $this->connexion->pdo();
        $note = $pdo->prepare('UPDATE vestiaire_enfants_enfants SET famille_enfant_id = :famille WHERE id = :id AND famille_enfant_id IS NULL');
        $note->execute(['id' => $id, 'famille' => $familleId]);
        if (1 !== $note->rowCount()) {
            throw new \LogicException('Enfant du Vestiaire déjà repris : E-'.$id);
        }
        $vetements = $pdo->prepare('UPDATE vestiaire_enfants_vetements SET enfant_ref = :famille WHERE enfant_id = :id');
        $vetements->execute(['id' => $id, 'famille' => $familleId]);

        return $vetements->rowCount();
    }

    /** Vêtements qui désignent un ancien enfant sans désigner encore un enfant du référentiel. */
    public function vetementsSansReference(): int
    {
        return (int) $this->connexion->pdo()->query('SELECT COUNT(*) FROM vestiaire_enfants_vetements WHERE enfant_id IS NOT NULL AND enfant_ref IS NULL')->fetchColumn();
    }

    /**
     * Vide les anciennes tables une fois la reprise contrôlée (la structure reste jusqu'à la
     * migration de rétention de la version suivante).
     *
     * @return array{enfants: int, foyers: int, vetements: int} lignes vidées
     */
    public function vider(): array
    {
        $pdo = $this->connexion->pdo();
        $vetements = $pdo->exec('UPDATE vestiaire_enfants_vetements SET enfant_id = NULL WHERE enfant_id IS NOT NULL');
        $foyers = $pdo->exec('DELETE FROM vestiaire_enfants_enfants_foyers');
        $enfants = $pdo->exec('DELETE FROM vestiaire_enfants_enfants');

        return ['enfants' => (int) $enfants, 'foyers' => (int) $foyers, 'vetements' => (int) $vetements];
    }
}
