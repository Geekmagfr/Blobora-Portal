<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Planning de résidence du module; aucune lecture des tables du référentiel Famille. */
final class PlanningDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return array<string, mixed>|null */
    public function pourEnfant(int $enfantId, bool $verrouiller = false): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM coparentalite_plannings WHERE enfant_id = :enfant AND actif = 1'.($verrouiller ? ' FOR UPDATE' : ''));
        $requete->execute(['enfant' => $enfantId]);
        $ligne = $requete->fetch();
        if (!\is_array($ligne)) {
            return null;
        }
        $ligne['id'] = (int) $ligne['id'];
        $ligne['enfant_id'] = (int) $ligne['enfant_id'];
        $ligne['parent_a_compte_id'] = null === $ligne['parent_a_compte_id'] ? null : (int) $ligne['parent_a_compte_id'];
        $ligne['parent_b_compte_id'] = null === $ligne['parent_b_compte_id'] ? null : (int) $ligne['parent_b_compte_id'];
        $ligne['version'] = (int) $ligne['version'];
        $ligne['is_demo'] = (bool) $ligne['is_demo'];
        $ligne['motif'] = json_decode((string) $ligne['motif_json'], true, 32, JSON_THROW_ON_ERROR);
        $ligne['vacances'] = json_decode((string) $ligne['vacances_json'], true, 32, JSON_THROW_ON_ERROR);
        $ligne['partage_compte_enfant'] = (bool) $ligne['partage_compte_enfant'];

        return $ligne;
    }

    /**
     * Enregistre ou remplace le planning si sa version n'a pas changé.
     *
     * @param array<string, mixed> $valeurs
     */
    public function enregistrer(int $enfantId, array $valeurs, int $versionAttendue, ?int $auteurId, bool $demo): bool
    {
        $pdo = $this->connexion->pdo();
        $existant = $this->pourEnfant($enfantId);
        $json = json_encode($valeurs['motif'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (null === $existant) {
            if (0 !== $versionAttendue) {
                return false;
            }
            $requete = $pdo->prepare('INSERT INTO coparentalite_plannings
                (enfant_id, parent_a_compte_id, parent_a_libelle, parent_b_compte_id, parent_b_libelle, date_debut, zone_scolaire, departement, lieu_passage, motif_json, vacances_json, partage_compte_enfant, is_demo, cree_par)
                VALUES (:enfant, :a_compte, :a_libelle, :b_compte, :b_libelle, :debut, :zone, :departement, :lieu, :motif, :vacances, :partage_enfant, :demo, :auteur)');
            $requete->execute(['enfant' => $enfantId, 'a_compte' => $valeurs['parent_a_compte_id'], 'a_libelle' => $valeurs['parent_a_libelle'],
                'b_compte' => $valeurs['parent_b_compte_id'], 'b_libelle' => $valeurs['parent_b_libelle'], 'debut' => $valeurs['date_debut'],
                'zone' => $valeurs['zone_scolaire'], 'departement' => $valeurs['departement'], 'lieu' => $valeurs['lieu_passage'], 'motif' => $json,
                'vacances' => json_encode($valeurs['vacances'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'partage_enfant' => $valeurs['partage_compte_enfant'] ? 1 : 0,
                'demo' => $demo ? 1 : 0, 'auteur' => $auteurId]);

            return true;
        }
        $requete = $pdo->prepare('UPDATE coparentalite_plannings SET parent_a_compte_id = :a_compte, parent_a_libelle = :a_libelle,
                parent_b_compte_id = :b_compte, parent_b_libelle = :b_libelle, date_debut = :debut, zone_scolaire = :zone,
                departement = :departement, lieu_passage = :lieu, motif_json = :motif, vacances_json = :vacances, partage_compte_enfant = :partage_enfant, version = version + 1
            WHERE enfant_id = :enfant AND version = :version AND actif = 1');
        $requete->execute(['enfant' => $enfantId, 'version' => $versionAttendue, 'a_compte' => $valeurs['parent_a_compte_id'], 'a_libelle' => $valeurs['parent_a_libelle'],
            'b_compte' => $valeurs['parent_b_compte_id'], 'b_libelle' => $valeurs['parent_b_libelle'], 'debut' => $valeurs['date_debut'],
            'zone' => $valeurs['zone_scolaire'], 'departement' => $valeurs['departement'], 'lieu' => $valeurs['lieu_passage'], 'motif' => $json,
            'vacances' => json_encode($valeurs['vacances'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'partage_enfant' => $valeurs['partage_compte_enfant'] ? 1 : 0]);

        return 1 === $requete->rowCount();
    }
}
