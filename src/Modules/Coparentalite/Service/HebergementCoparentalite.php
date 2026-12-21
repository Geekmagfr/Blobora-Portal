<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Service;

use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Enfant\HebergementEnfantsInterface;
use Blobora\Core\Domain\Enfant\HebergementJour;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Modules\Coparentalite\Domain\CalculateurCalendrier;
use Blobora\Modules\Coparentalite\Domain\CalendrierScolaireOfficiel;
use Blobora\Modules\Coparentalite\Domain\MotifGarde;
use Blobora\Modules\Coparentalite\Domain\PartageVacances;
use Blobora\Modules\Coparentalite\Infrastructure\PlanningDepot;
use Blobora\Modules\Coparentalite\Infrastructure\PropositionDepot;

/** Fournit au CORE les nuits résolues, sans exposer la règle ou les comptes de l'autre enfant. */
final class HebergementCoparentalite implements HebergementEnfantsInterface
{
    public function __construct(
        private readonly PlanningDepot $plannings,
        private readonly EnfantsInterface $enfants,
        private readonly CalculateurCalendrier $calculateur,
        private readonly CalendrierScolaireOfficiel $calendriers,
        private readonly PartageVacances $partageVacances,
        private readonly PropositionDepot $propositions,
    ) {
    }

    public function disponible(): bool
    {
        return true;
    }

    public function hebergements(Utilisateur $compte, int $enfantId, \DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        $enfant = $this->enfants->enfant($compte, $enfantId);
        if (null === $enfant) {
            return [];
        }
        $planning = $this->plannings->pourEnfant($enfantId);
        if (null === $planning || !\is_array($planning['motif'])) {
            return [];
        }
        if ($enfant->compteEnfant === $compte->id && empty($planning['partage_compte_enfant'])) {
            return [];
        }
        $motif = MotifGarde::depuisTableau($planning['motif']);
        $resultat = [];
        $jours = $this->calculateur->calculer($motif, $du, $au);
        $periodes = [];
        foreach (range((int) $du->format('Y') - 1, (int) $au->format('Y') + 1) as $annee) {
            try {
                array_push($periodes, ...$this->calendriers->periodes((string) $planning['zone_scolaire'], $annee));
            } catch (\OutOfBoundsException) {
            }
        }
        $jours = $this->partageVacances->appliquer($jours, $periodes, $planning['vacances'] ?? ['mode' => 'aucun', 'parent_debut' => 'a']);
        $jours = $this->calculateur->appliquerExceptions($jours, $this->propositions->exceptions($enfantId, $du, $au));
        foreach ($jours as $jour) {
            if (!$jour->connu || null === $jour->parentNuit) {
                continue;
            }
            $parentA = 'a' === $jour->parentNuit;
            $libelle = (string) $planning[$parentA ? 'parent_a_libelle' : 'parent_b_libelle'];
            $compteId = $planning[$parentA ? 'parent_a_compte_id' : 'parent_b_compte_id'];
            $resultat[] = new HebergementJour($jour->date, 'Chez '.mb_substr($libelle, 0, 55), null, $compteId);
        }

        return $resultat;
    }
}
