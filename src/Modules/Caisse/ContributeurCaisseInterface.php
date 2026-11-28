<?php

declare(strict_types=1);

namespace Blobora\Modules\Caisse;

use Blobora\Core\Kernel\Container;
use Blobora\Modules\Caisse\Service\LiaisonEncaissementInterface;

/** Implémentée par le module d'un module qui dépend de la Caisse (Adhérents) pour réagir à ses annulations. */
interface ContributeurCaisseInterface
{
    /** @return list<LiaisonEncaissementInterface> */
    public function liaisonsCaisse(Container $conteneur): array;
}
