<?php

declare(strict_types=1);

namespace Blobora\Modules\Caisse\Service;

use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Modules\Caisse\ContributeurCaisseInterface;

/** Liaisons déclarées par les modules actifs, résolues au moment d'une annulation. */
final class LiaisonsCaisse
{
    public function __construct(private readonly ModuleRegistry $modules, private readonly Container $conteneur)
    {
    }

    public function pour(string $entiteType): ?LiaisonEncaissementInterface
    {
        foreach ($this->modules->actifs() as $module) {
            if (!$module instanceof ContributeurCaisseInterface) {
                continue;
            }
            foreach ($module->liaisonsCaisse($this->conteneur) as $liaison) {
                if ($liaison->entiteType() === $entiteType) {
                    return $liaison;
                }
            }
        }

        return null;
    }
}
