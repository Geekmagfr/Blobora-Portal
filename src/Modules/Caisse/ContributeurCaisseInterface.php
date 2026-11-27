<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse;

use PortailAsso\Core\Kernel\Container;
use PortailAsso\Modules\Caisse\Service\LiaisonEncaissementInterface;

/** Implémentée par le module d'un module qui dépend de la Caisse (Adhérents) pour réagir à ses annulations. */
interface ContributeurCaisseInterface
{
    /** @return list<LiaisonEncaissementInterface> */
    public function liaisonsCaisse(Container $conteneur): array;
}
