<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/**
 * Règle de calcul de la disponibilité (SPECIFICATION.md §6), par priorité :
 * corbeille > sorti > confié > prêté > réservé > en intervention > disponible.
 * `stock_objets.disponibilite_cache` n'est que le résultat mémorisé de ce calcul.
 */
final class DisponibiliteCalculator
{
    public static function calculer(FaitsDisponibilite $faits): Disponibilite
    {
        return match (true) {
            $faits->dansLaCorbeille => Disponibilite::Corbeille,
            $faits->sorti => Disponibilite::Sorti,
            $faits->confie && EtapeConfie::Rendu === $faits->etapeConfie => Disponibilite::Sorti,
            $faits->confie => match ($faits->etapeConfie) {
                EtapeConfie::EnCours => Disponibilite::ConfieEnCours,
                EtapeConfie::ARecuperer => Disponibilite::ConfieARecuperer,
                default => Disponibilite::ConfieDepose,
            },
            $faits->pretActif => Disponibilite::Prete,
            $faits->pretAVenir => Disponibilite::Reserve,
            $faits->interventionBloquante => Disponibilite::EnIntervention,
            default => Disponibilite::Disponible,
        };
    }
}
