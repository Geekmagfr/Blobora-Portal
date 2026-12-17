<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Modules\Maison_patrimoine\Domain\Rattachement;

/** Interventions d'un chantier (SPECIFICATION §6). */
final class InterventionsChantierController extends InterventionsController
{
    protected function rattachement(string $code): Rattachement
    {
        return Rattachement::chantier($this->chantiers->parCode($code) ?? throw HttpException::introuvable());
    }
}
