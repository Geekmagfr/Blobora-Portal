<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Service;

use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Modules\Coparentalite\Infrastructure\PlanningDepot;
use Blobora\Modules\Coparentalite\Infrastructure\PropositionDepot;

/** Propositions bilatérales dont les dates n'affectent la garde qu'après acceptation. */
final class EchangesGarde
{
    public function __construct(
        private readonly Connexion $connexion,
        private readonly PlanningDepot $plannings,
        private readonly PropositionDepot $propositions,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $entree
     *
     * @return array{erreur: string|null, proposition_id: int|null}
     */
    public function proposer(array $entree, Enfant $enfant, Utilisateur $auteur): array
    {
        $planning = $this->plannings->pourEnfant($enfant->id);
        if (null === $planning) {
            return ['erreur' => 'coparentalite.erreurs.planning_absent', 'proposition_id' => null];
        }
        [$erreur, $dates, $parent, $commentaire, $destinataire] = $this->valider($entree, $planning, $auteur->id);
        if (null !== $erreur) {
            return ['erreur' => $erreur, 'proposition_id' => null];
        }

        return $this->connexion->transaction(function () use ($enfant, $auteur, $planning, $dates, $parent, $commentaire, $destinataire): array {
            $id = $this->propositions->creer(['enfant_id' => $enfant->id, 'proposition_parent_id' => null, 'propose_par' => $auteur->id,
                'destinataire_id' => $destinataire, 'date_debut' => $dates[0], 'date_fin' => $dates[1], 'parent_garde' => $parent,
                'commentaire' => $commentaire, 'version_planning' => $planning['version'], 'statut' => 'en_attente', 'is_demo' => $auteur->estDemo]);
            $details = ['date_debut' => $dates[0], 'date_fin' => $dates[1], 'parent_garde' => $parent, 'version_planning' => $planning['version']];
            $this->propositions->decision($id, $auteur->id, 'proposee', $details, $auteur->estDemo);
            $this->journal->ecrire($auteur, 'coparentalite.proposition', 'proposer', ['entite_id' => $id, 'entite_code' => 'COP-'.$id,
                'contexte' => ['enfant_id' => $enfant->id, 'version_planning' => $planning['version']]]);

            return ['erreur' => null, 'proposition_id' => $id];
        });
    }

    /**
     * @param array<string, mixed> $entree
     *
     * @return array{erreur: string|null, proposition_id: int|null}
     */
    public function repondre(int $propositionId, string $action, array $entree, Enfant $enfant, Utilisateur $acteur): array
    {
        if (!\in_array($action, ['accepter', 'refuser', 'contreproposer'], true)) {
            return ['erreur' => 'coparentalite.erreurs.decision', 'proposition_id' => null];
        }

        return $this->connexion->transaction(function () use ($propositionId, $action, $entree, $enfant, $acteur): array {
            $proposition = $this->propositions->verrouiller($propositionId);
            if (null === $proposition || $proposition['enfant_id'] !== $enfant->id || $proposition['destinataire_id'] !== $acteur->id || 'en_attente' !== $proposition['statut']) {
                return ['erreur' => 'coparentalite.erreurs.proposition_inaccessible', 'proposition_id' => null];
            }
            $planning = $this->plannings->pourEnfant($enfant->id, true);
            if (null === $planning) {
                return ['erreur' => 'coparentalite.erreurs.planning_absent', 'proposition_id' => null];
            }
            if ('accepter' === $action || 'refuser' === $action) {
                $nouveauStatut = 'accepter' === $action ? 'acceptee' : 'refusee';
                if (!$this->propositions->changerStatut($propositionId, 'en_attente', $nouveauStatut)) {
                    return ['erreur' => 'coparentalite.erreurs.proposition_inaccessible', 'proposition_id' => null];
                }
                $typeEvenement = 'accepter' === $action ? 'accepter' : 'refuser';
                if ('accepter' === $action && $planning['version'] !== $proposition['version_planning']) {
                    $this->propositions->changerStatut($propositionId, 'acceptee', 'obsolete');
                    $this->propositions->decision($propositionId, $acteur->id, 'obsoletisee', ['version_courante' => $planning['version']], $acteur->estDemo);
                    $this->journal->ecrire($acteur, 'coparentalite.proposition', 'obsolete', ['entite_id' => $propositionId, 'entite_code' => 'COP-'.$propositionId]);

                    return ['erreur' => 'coparentalite.erreurs.planning_modifie', 'proposition_id' => null];
                }
                if ('accepter' === $action) {
                    $this->propositions->remplacerExceptions($enfant->id, self::jours($proposition['date_debut'], $proposition['date_fin']), $proposition['parent_garde'], $propositionId, $acteur->estDemo);
                }
                $this->propositions->decision($propositionId, $acteur->id, $typeEvenement, ['statut' => $nouveauStatut], $acteur->estDemo);
                $this->journal->ecrire($acteur, 'coparentalite.proposition', $typeEvenement, ['entite_id' => $propositionId, 'entite_code' => 'COP-'.$propositionId]);

                return ['erreur' => null, 'proposition_id' => $propositionId];
            }

            [$erreur, $dates, $parent, $commentaire] = $this->valider($entree, $planning, $acteur->id, $proposition['propose_par']);
            if (null !== $erreur) {
                return ['erreur' => $erreur, 'proposition_id' => null];
            }
            if (!$this->propositions->changerStatut($propositionId, 'en_attente', 'contre_proposee')) {
                return ['erreur' => 'coparentalite.erreurs.proposition_inaccessible', 'proposition_id' => null];
            }
            $contreId = $this->propositions->creer(['enfant_id' => $enfant->id, 'proposition_parent_id' => $propositionId, 'propose_par' => $acteur->id,
                'destinataire_id' => $proposition['propose_par'], 'date_debut' => $dates[0], 'date_fin' => $dates[1], 'parent_garde' => $parent,
                'commentaire' => $commentaire, 'version_planning' => $planning['version'], 'statut' => 'en_attente', 'is_demo' => $acteur->estDemo]);
            $this->propositions->decision($propositionId, $acteur->id, 'contreproposee', ['proposition_suivante' => $contreId], $acteur->estDemo);
            $this->propositions->decision($contreId, $acteur->id, 'contreproposition_creee', ['proposition_parent_id' => $propositionId], $acteur->estDemo);
            $this->journal->ecrire($acteur, 'coparentalite.proposition', 'contreproposer', ['entite_id' => $propositionId, 'entite_code' => 'COP-'.$propositionId,
                'contexte' => ['proposition_suivante' => $contreId]]);

            return ['erreur' => null, 'proposition_id' => $contreId];
        });
    }

    /**
     * @param array<string, mixed> $entree
     * @param array<string, mixed> $planning
     *
     * @return array{0: string|null, 1: array{0: string, 1: string}|null, 2: string|null, 3: string|null, 4?: int|null}
     */
    private function valider(array $entree, array $planning, int $auteurId, ?int $destinataireForce = null): array
    {
        $a = $planning['parent_a_compte_id'];
        $b = $planning['parent_b_compte_id'];
        if (null === $a || null === $b || $a === $b) {
            return ['coparentalite.erreurs.parents', null, null, null, null];
        }
        if (!\in_array($auteurId, [$a, $b], true)) {
            return ['coparentalite.erreurs.rattachement', null, null, null, null];
        }
        $destinataire = $destinataireForce ?? ($auteurId === $a ? $b : $a);
        $debut = self::date((string) ($entree['date_debut'] ?? ''));
        $fin = self::date((string) ($entree['date_fin'] ?? ''));
        if (null === $debut || null === $fin || $fin < $debut || $debut->diff($fin)->days > 59) {
            return ['coparentalite.erreurs.dates_echange', null, null, null, null];
        }
        $parent = (string) ($entree['parent_garde'] ?? '');
        if (!\in_array($parent, ['a', 'b'], true)) {
            return ['coparentalite.erreurs.parent', null, null, null, null];
        }
        $commentaire = \is_string($entree['commentaire'] ?? null) ? mb_substr(trim($entree['commentaire']), 0, 1000) : '';

        return [null, [$debut->format('Y-m-d'), $fin->format('Y-m-d')], $parent, '' === $commentaire ? null : $commentaire, $destinataire];
    }

    /** @return list<string> */
    private static function jours(string $debut, string $fin): array
    {
        $jours = [];
        for ($jour = new \DateTimeImmutable($debut, new \DateTimeZone('Europe/Paris')); $jour <= new \DateTimeImmutable($fin, new \DateTimeZone('Europe/Paris')); $jour = $jour->modify('+1 day')) {
            $jours[] = $jour->format('Y-m-d');
        }

        return $jours;
    }

    private static function date(string $valeur): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur, new \DateTimeZone('Europe/Paris'));
        $erreurs = \DateTimeImmutable::getLastErrors();

        return false !== $date && (false === $erreurs || (0 === $erreurs['warning_count'] && 0 === $erreurs['error_count'])) && $date->format('Y-m-d') === $valeur ? $date : null;
    }
}
