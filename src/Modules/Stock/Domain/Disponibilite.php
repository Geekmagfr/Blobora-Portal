<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/** Disponibilité calculée d'un objet (SPECIFICATION.md §6) — jamais saisie. */
enum Disponibilite: string
{
    case Disponible = 'disponible';
    case Reserve = 'reserve';
    case Prete = 'prete';
    case EnIntervention = 'en_intervention';
    case ConfieDepose = 'confie_depose';
    case ConfieEnCours = 'confie_en_cours';
    case ConfieARecuperer = 'confie_a_recuperer';
    case Sorti = 'sorti';
    case Corbeille = 'corbeille';
}
