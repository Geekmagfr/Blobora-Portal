<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Modules\Maison_patrimoine\Domain\Rattachement;

/** Interventions d'un équipement (SPECIFICATION §6). */
final class InterventionsEquipementController extends InterventionsController
{
    protected function rattachement(string $code): Rattachement
    {
        return Rattachement::equipement($this->equipements->parCode($code) ?? throw HttpException::introuvable());
    }
}
