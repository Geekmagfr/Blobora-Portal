<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Vestiaire_enfants\Domain\StatutDemande;
use Blobora\Modules\Vestiaire_enfants\Service\PorteeEnfants;

/** Demandes de vêtements entre foyers et vêtements demandés. */
final class DemandeDepot
{
    private const ORDRE = "FIELD(d.statut, 'attente', 'acceptee', 'refusee', 'apportee', 'annulee'), COALESCE(d.date_souhaitee, '9999-12-31'), d.cree_le DESC";

    public function __construct(private readonly Connexion $connexion, private readonly PorteeEnfants $portee)
    {
    }

    public function creer(string $code, int $demandeur, ?string $date, ?string $message): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO vestiaire_enfants_demandes (code, demandeur_id, date_souhaitee, message) VALUES (:code, :demandeur, :date, :message)')
            ->execute(['code' => $code, 'demandeur' => $demandeur, 'date' => $date, 'message' => $message]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function ajouterVetement(int $demandeId, int $vetementId, ?int $detenteur, ?int $proprietaire): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO vestiaire_enfants_demandes_vetements (demande_id, vetement_id, detenteur_id, proprietaire_id) VALUES (:demande, :vetement, :detenteur, :proprietaire)')
            ->execute(['demande' => $demandeId, 'vetement' => $vetementId, 'detenteur' => $detenteur, 'proprietaire' => $proprietaire]);
    }

    /** Statut actuel, ligne verrouillée (transition sûre en concurrence). */
    public function statutVerrouille(int $id): ?StatutDemande
    {
        $requete = $this->connexion->pdo()->prepare('SELECT statut FROM vestiaire_enfants_demandes WHERE id = :id FOR UPDATE');
        $requete->execute(['id' => $id]);
        $statut = $requete->fetchColumn();

        return \is_string($statut) ? StatutDemande::from($statut) : null;
    }

    public function changerStatut(int $id, StatutDemande $statut, int $auteur, ?string $reponse, bool $close): void
    {
        $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_demandes SET statut = :statut, reponse = COALESCE(:reponse, reponse), repondu_par = :auteur, repondu_le = UTC_TIMESTAMP(),
            close_le = '.($close ? 'UTC_TIMESTAMP()' : 'NULL').' WHERE id = :id')
            ->execute(['id' => $id, 'statut' => $statut->value, 'reponse' => $reponse, 'auteur' => $auteur]);
    }

    public function noterApport(int $demandeId, int $vetementId): void
    {
        $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_demandes_vetements SET apporte_le = UTC_TIMESTAMP() WHERE demande_id = :demande AND vetement_id = :vetement')
            ->execute(['demande' => $demandeId, 'vetement' => $vetementId]);
    }

    /** @return array<string, mixed>|null avec ses vêtements et ses destinataires */
    public function parCode(string $code): ?array
    {
        return $this->une('d.code = :cle', ['cle' => $code]);
    }

    /** @return array<string, mixed>|null */
    public function parId(int $id): ?array
    {
        return $this->une('d.id = :cle', ['cle' => $id]);
    }

    /** @return list<array<string, mixed>> demandes reçues par un foyer (détenteur ou propriétaire, jamais les siennes) */
    public function recues(int $foyer, bool $ouvertesSeulement = false, int $limite = 100): array
    {
        return $this->plusieurs('d.demandeur_id <> :f1 AND EXISTS (SELECT 1 FROM vestiaire_enfants_demandes_vetements x WHERE x.demande_id = d.id AND (x.detenteur_id = :f2 OR x.proprietaire_id = :f3))'
            .($ouvertesSeulement ? " AND d.statut IN ('attente', 'acceptee')" : ''), ['f1' => $foyer, 'f2' => $foyer, 'f3' => $foyer], $limite);
    }

    /** @return list<array<string, mixed>> */
    public function envoyees(int $foyer, bool $ouvertesSeulement = false, int $limite = 100): array
    {
        return $this->plusieurs('d.demandeur_id = :f'.($ouvertesSeulement ? " AND d.statut IN ('attente', 'acceptee')" : ''), ['f' => $foyer], $limite);
    }

    /** @return list<array<string, mixed>> */
    public function toutes(bool $ouvertesSeulement = false, int $limite = 100): array
    {
        return $this->plusieurs($ouvertesSeulement ? "d.statut IN ('attente', 'acceptee')" : '1 = 1', [], $limite);
    }

    /** @return list<array<string, mixed>> demandes ouvertes portant sur un vêtement */
    public function ouvertesDuVetement(int $vetementId): array
    {
        return $this->plusieurs("d.statut IN ('attente', 'acceptee') AND EXISTS (SELECT 1 FROM vestiaire_enfants_demandes_vetements x WHERE x.demande_id = d.id AND x.vetement_id = :v)", ['v' => $vetementId], 20);
    }

    /**
     * @param array<string, int|string> $parametres
     *
     * @return array<string, mixed>|null
     */
    private function une(string $condition, array $parametres): ?array
    {
        return $this->plusieurs($condition, $parametres, 1)[0] ?? null;
    }

    /**
     * @param array<string, int|string> $parametres
     *
     * @return list<array<string, mixed>>
     */
    private function plusieurs(string $condition, array $parametres, int $limite): array
    {
        $requete = $this->connexion->pdo()->prepare("SELECT d.* FROM vestiaire_enfants_demandes d WHERE {$condition} ORDER BY ".self::ORDRE.' LIMIT '.max(1, $limite));
        $requete->execute($parametres);
        $demandes = array_values(array_filter($requete->fetchAll(), 'is_array'));
        if ([] === $demandes) {
            return [];
        }
        $ids = array_map(static fn (array $d): int => (int) $d['id'], $demandes);
        $elements = $this->connexion->pdo()->prepare('SELECT x.*, v.code AS vetement_code, v.nom AS vetement_nom, v.statut AS vetement_statut, v.supprime_le AS vetement_supprime_le,
                cat.libelle AS categorie, ta.libelle AS taille, e.prenom AS enfant_prenom, v.enfant_ref, v.localisation_id,
                (SELECT COUNT(*) FROM vestiaire_enfants_prets p WHERE p.vetement_id = v.id AND p.statut = \'actif\') AS prete
            FROM vestiaire_enfants_demandes_vetements x
            JOIN vestiaire_enfants_vetements v ON v.id = x.vetement_id
            JOIN vestiaire_enfants_valeurs cat ON cat.id = v.categorie_id
            LEFT JOIN vestiaire_enfants_valeurs ta ON ta.id = v.taille_id
            LEFT JOIN vestiaire_enfants_enfants e ON e.id = v.enfant_id
            WHERE x.demande_id IN ('.implode(', ', array_fill(0, \count($ids), '?')).') ORDER BY v.id');
        $elements->execute($ids);
        $parDemande = [];
        // Prénom de l'enfant (après la reprise : référentiel commun) ; les demandes restent celles des foyers concernés.
        foreach ($this->portee->nommer(array_values(array_filter($elements->fetchAll(), 'is_array'))) as $x) {
            $parDemande[(int) $x['demande_id']][] = $x;
        }
        foreach ($demandes as &$d) {
            $d['vetements'] = $parDemande[(int) $d['id']] ?? [];
            $destinataires = [];
            foreach ($d['vetements'] as $x) {
                foreach (['detenteur_id', 'proprietaire_id'] as $cle) {
                    if (null !== $x[$cle] && (int) $x[$cle] !== (int) $d['demandeur_id']) {
                        $destinataires[(int) $x[$cle]] = true;
                    }
                }
            }
            $d['destinataires'] = array_keys($destinataires);
        }
        unset($d);

        return $demandes;
    }
}
