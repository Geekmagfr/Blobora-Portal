<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Enfant\EnfantAImporter;
use Blobora\Core\Domain\Enfant\ImportEnfantsInterface;
use Blobora\Core\Domain\Enfant\ImportRefuse;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\EnfantDepot;
use Psr\Log\LoggerInterface;

/**
 * Reprise des enfants du Vestiaire dans le référentiel commun (VDE-03,
 * docs/specifications/reprise-enfants-vestiaire.md §3.2 et §3.3, ADR 0057).
 *
 * Idempotente, une transaction par enfant : rapprochement d'un enfant déjà présent
 * (les comptes manquants lui sont ajoutés, aucun n'est retiré), sinon création ; les
 * vêtements pointent ensuite l'enfant du référentiel. Quand plus rien n'attend :
 * contrôle, bascule (`vestiaire_enfants.enfants_repris` = 1) et vidage des anciennes
 * tables, dans une dernière transaction. Lancée par la tâche planifiée, l'écran
 * d'administration ou la commande ; jamais par une migration.
 */
final class RepriseEnfants
{
    public const TYPE = 'vestiaire_enfants.enfant';

    public function __construct(
        private readonly EnfantDepot $anciens,
        private readonly ImportEnfantsInterface $import,
        private readonly ParametreDepot $parametres,
        private readonly PorteeEnfants $portee,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array{total: int, repris: int, termine: bool} */
    public function etat(): array
    {
        return $this->anciens->nombres() + ['termine' => $this->portee->repris()];
    }

    /**
     * Bilan : les erreurs sont des clés de traduction distinctes.
     *
     * @param ?Utilisateur $auteur null pour la tâche planifiée et la commande
     *
     * @return array{traites: int, crees: int, rapproches: int, erreurs: list<string>, termine: bool, vides: int}
     */
    public function reprendre(?Utilisateur $auteur): array
    {
        $bilan = ['traites' => 0, 'crees' => 0, 'rapproches' => 0, 'erreurs' => [], 'termine' => false, 'vides' => 0];
        if ($this->portee->repris()) {
            return ['termine' => true] + $bilan;
        }
        if (!$this->import->disponible()) {
            return ['erreurs' => ['core.referentiel.import_indisponible']] + $bilan;
        }
        if (!$this->anciens->verrouillerReprise()) {
            return ['erreurs' => ['vestiaire_enfants.reprise.erreurs.en_cours']] + $bilan;
        }
        try {
            return $this->reprendreSousVerrou($auteur, $bilan);
        } finally {
            $this->anciens->libererReprise();
        }
    }

    /**
     * @param array{traites: int, crees: int, rapproches: int, erreurs: list<string>, termine: bool, vides: int} $bilan
     *
     * @return array{traites: int, crees: int, rapproches: int, erreurs: list<string>, termine: bool, vides: int}
     */
    private function reprendreSousVerrou(?Utilisateur $auteur, array $bilan): array
    {
        foreach ($this->anciens->aReprendre() as $enfant) {
            try {
                $rapproche = $this->connexion->transaction(fn (): ?bool => $this->reprendreUn($enfant, $auteur));
                if (null === $rapproche) {
                    continue;
                }
                ++$bilan['traites'];
                ++$bilan[$rapproche ? 'rapproches' : 'crees'];
            } catch (ImportRefuse $e) {
                $bilan['erreurs'][] = $e->cle;
            } catch (\PDOException|\LogicException $e) {
                $this->logger->error('Reprise d\'un enfant du Vestiaire impossible (E-{id}) : {message}', ['id' => $enfant['id'], 'message' => $e->getMessage()]);
                $bilan['erreurs'][] = 'vestiaire_enfants.reprise.erreurs.technique';
            }
        }
        $bilan['erreurs'] = array_values(array_unique($bilan['erreurs']));
        if ([] === $bilan['erreurs']) {
            $bilan['vides'] = $this->terminer($auteur);
            $bilan['termine'] = $this->portee->repris();
            if (!$bilan['termine']) {
                $bilan['erreurs'][] = 'vestiaire_enfants.reprise.erreurs.controle';
            }
        }

        return $bilan;
    }

    /**
     * @param array{id: int, famille_enfant_id: ?int, prenom: string, date_naissance: ?string, actif: bool, is_demo: bool, supprime_le: ?string, foyers: list<int>} $enfant
     *
     * @return ?bool vrai si rapproché d'un enfant existant ; null si déjà repris entre-temps
     */
    private function reprendreUn(array $enfant, ?Utilisateur $auteur): ?bool
    {
        // Ligne verrouillée puis relue : jamais deux créations pour le même enfant.
        if (!$this->anciens->verrouillerAReprendre($enfant['id'])) {
            return null;
        }
        $id = $this->import->chercher($enfant['prenom'], $enfant['date_naissance'], $enfant['foyers']);
        $rapproche = null !== $id;
        if (null !== $id) {
            $this->import->rattacher($id, $enfant['foyers'], $auteur);
        } else {
            $corbeille = null === $enfant['supprime_le'] ? null : new \DateTimeImmutable($enfant['supprime_le'], new \DateTimeZone('UTC'));
            $id = $this->import->creer(new EnfantAImporter($enfant['prenom'], $enfant['date_naissance'], null, $enfant['actif'], $corbeille, $enfant['is_demo'], $enfant['foyers']), $auteur);
        }
        $vetements = $this->anciens->noterReprise($enfant['id'], $id);
        // Sans prénom ni date : seulement les identifiants, comme le journal de Famille.
        $this->journal->ecrire($auteur, self::TYPE, 'reprise', ['entite_id' => $enfant['id'], 'entite_code' => 'E-'.$enfant['id'],
            'contexte' => ['famille' => 'E-'.$id, 'rapproche' => $rapproche, 'vetements' => $vetements]]);

        return $rapproche;
    }

    /** Contrôle, bascule et vidage ; rend le nombre d'anciens enfants vidés (0 si le contrôle échoue). */
    private function terminer(?Utilisateur $auteur): int
    {
        return $this->connexion->transaction(function () use ($auteur): int {
            $this->portee->oublier();
            if ($this->portee->repris()) {
                return 0;
            }
            $nombres = $this->anciens->nombres();
            if ($nombres['repris'] !== $nombres['total'] || $this->anciens->vetementsSansReference() > 0) {
                return 0;
            }
            $this->parametres->ecrire(PorteeEnfants::PARAMETRE, '1', $auteur);
            $vides = $this->anciens->vider();
            $this->journal->ecrire($auteur, self::TYPE, 'vidage', ['contexte' => $vides]);
            $this->portee->oublier();

            return $vides['enfants'];
        });
    }
}
