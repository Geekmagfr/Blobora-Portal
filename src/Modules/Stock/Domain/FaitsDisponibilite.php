<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/**
 * Faits dont dépend la disponibilité d'un objet. Chaque phase alimente les
 * siens : corbeille et sortie (phases 6 et 13), détention confiée (9), prêts
 * (10), interventions bloquantes (11). Les valeurs par défaut décrivent un objet
 * de l'association, en stock, sans prêt ni intervention.
 */
final readonly class FaitsDisponibilite
{
    /** @param 'depose'|'en_cours'|'a_recuperer'|null $etapeConfie */
    public function __construct(
        public bool $dansLaCorbeille = false,
        public bool $sorti = false,
        public bool $confie = false,
        public ?string $etapeConfie = null,
        public bool $pretActif = false,
        public bool $pretAVenir = false,
        public bool $interventionBloquante = false,
    ) {
    }
}
