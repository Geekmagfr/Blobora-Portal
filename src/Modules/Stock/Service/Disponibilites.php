<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\DisponibiliteCalculator;
use PortailAsso\Modules\Stock\Domain\FaitsDisponibilite;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Domain\Pret\StatutPret;
use PortailAsso\Modules\Stock\Infrastructure\InterventionDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\PretDepot;

/**
 * Rassemble les faits d'un objet (fiche, prêt actif, intervention bloquante ouverte)
 * et en déduit sa disponibilité par DisponibiliteCalculator. Seul endroit qui
 * remplit `disponibilite_cache` à partir des données réelles.
 */
final class Disponibilites
{
    public function __construct(
        private readonly ObjetDepot $objets,
        private readonly PretDepot $prets,
        private readonly InterventionDepot $interventions,
    ) {
    }

    public function calculer(Objet $objet): Disponibilite
    {
        $ligne = $this->prets->ligneActive($objet->id);

        return self::deduire($objet, $ligne['statut'] ?? null, $this->interventions->bloquanteOuverte($objet->id));
    }

    /**
     * Même calcul que calculer(), pour tous les objets, en trois requêtes (maintenance).
     *
     * @return \Generator<int, array{0: Objet, 1: Disponibilite}> par identifiant d'objet
     */
    public function calculerTout(): \Generator
    {
        $statuts = $this->prets->statutsActifs();
        $bloquees = $this->interventions->objetsBloques();
        foreach ($this->objets->tous() as $id => $objet) {
            yield $id => [$objet, self::deduire($objet, $statuts[$id] ?? null, isset($bloquees[$id]))];
        }
    }

    private static function deduire(Objet $objet, ?StatutPret $statutPret, bool $interventionBloquante): Disponibilite
    {
        $faits = $objet->faitsDisponibilite();

        return DisponibiliteCalculator::calculer(new FaitsDisponibilite(
            dansLaCorbeille: $faits->dansLaCorbeille,
            sorti: $faits->sorti,
            confie: $faits->confie,
            etapeConfie: $faits->etapeConfie,
            pretActif: StatutPret::EnCours === $statutPret,
            pretAVenir: StatutPret::Reserve === $statutPret,
            interventionBloquante: $interventionBloquante,
        ));
    }

    /** Recalcule et mémorise ; à appeler dans la transaction de chaque événement. */
    public function recalculer(int $objetId): Disponibilite
    {
        $objet = $this->objets->parId($objetId) ?? throw new \LogicException('Objet introuvable : '.$objetId);
        $disponibilite = $this->calculer($objet);
        $this->objets->enregistrerDisponibilite($objet->id, $disponibilite);

        return $disponibilite;
    }
}
