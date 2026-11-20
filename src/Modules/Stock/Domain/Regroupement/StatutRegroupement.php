<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Regroupement;

/** Un regroupement clos garde son contenu pour l'historique ; un ensemble clos libère ses objets. */
enum StatutRegroupement: string
{
    case Actif = 'actif';
    case Clos = 'clos';
}
