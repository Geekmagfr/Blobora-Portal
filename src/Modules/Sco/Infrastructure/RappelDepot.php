<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Tables `sco_rappels_coupes` et `sco_rappels_envoyes`. */
final class RappelDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function estCoupe(int $compteId): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM sco_rappels_coupes WHERE utilisateur_id = :id');
        $requete->execute(['id' => $compteId]);

        return (int) $requete->fetchColumn() > 0;
    }

    public function couper(int $compteId, bool $coupe): void
    {
        $this->connexion->pdo()->prepare($coupe ? 'INSERT IGNORE INTO sco_rappels_coupes (utilisateur_id) VALUES (:id)' : 'DELETE FROM sco_rappels_coupes WHERE utilisateur_id = :id')->execute(['id' => $compteId]);
    }

    /** Réserve le rappel de ce jour pour ce compte ; faux s'il l'était déjà. */
    public function reserver(string $jour, int $compteId): bool
    {
        $requete = $this->connexion->pdo()->prepare('INSERT IGNORE INTO sco_rappels_envoyes (jour, utilisateur_id) VALUES (:jour, :id)');
        $requete->execute(['jour' => $jour, 'id' => $compteId]);

        return 1 === $requete->rowCount();
    }

    /** Oublie les traces de plus de 30 jours. */
    public function purger(string $avant): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM sco_rappels_envoyes WHERE jour < :avant')->execute(['avant' => $avant]);
    }
}
