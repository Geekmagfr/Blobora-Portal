<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Table `sco_acces_enfants` : sans ligne, tout est fermé (SPECIFICATION §3.3). */
final class AccesDepot
{
    public const INTERRUPTEURS = ['liens', 'documents', 'notes'];

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return array{liens: bool, documents: bool, notes: bool, version: int} */
    public function de(int $enfantId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT liens, documents, notes, version FROM sco_acces_enfants WHERE enfant_id = :enfant');
        $requete->execute(['enfant' => $enfantId]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);
        if (!\is_array($ligne)) {
            return ['liens' => false, 'documents' => false, 'notes' => false, 'version' => 0];
        }

        return ['liens' => 1 === (int) $ligne['liens'], 'documents' => 1 === (int) $ligne['documents'], 'notes' => 1 === (int) $ligne['notes'], 'version' => (int) $ligne['version']];
    }

    /**
     * Interrupteur « Liens scolaires » de plusieurs enfants (fermé quand aucune ligne).
     *
     * @param list<int> $enfants
     *
     * @return array<int, bool> enfant => ouvert
     */
    public function liensOuverts(array $enfants): array
    {
        $ouverts = array_fill_keys($enfants, false);
        if ([] === $enfants) {
            return $ouverts;
        }
        $requete = $this->connexion->pdo()->prepare('SELECT enfant_id FROM sco_acces_enfants WHERE liens = 1 AND enfant_id IN ('.InscriptionDepot::marques($enfants).')');
        $requete->execute($enfants);
        foreach ($requete->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $ouverts[(int) $id] = true;
        }

        return $ouverts;
    }

    /**
     * @param array{liens: bool, documents: bool, notes: bool} $valeurs
     *
     * @return bool faux si la ligne a changé entre-temps
     */
    public function enregistrer(int $enfantId, int $version, array $valeurs): bool
    {
        $v = array_map(static fn (bool $b): int => $b ? 1 : 0, $valeurs);
        if (0 === $version) {
            $requete = $this->connexion->pdo()->prepare('INSERT IGNORE INTO sco_acces_enfants (enfant_id, liens, documents, notes) VALUES (:enfant, :liens, :documents, :notes)');
        } else {
            $requete = $this->connexion->pdo()->prepare('UPDATE sco_acces_enfants SET liens = :liens, documents = :documents, notes = :notes, version = version + 1 WHERE enfant_id = :enfant AND version = :version');
            $v['version'] = $version;
        }
        $requete->execute(['enfant' => $enfantId] + $v);

        return 1 === $requete->rowCount();
    }
}
