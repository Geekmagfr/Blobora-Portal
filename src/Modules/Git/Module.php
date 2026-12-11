<?php

declare(strict_types=1);

namespace Blobora\Modules\Git;

use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Modules\Git\Infrastructure\ConfigurationGit;
use Blobora\Modules\Git\Infrastructure\DepotAutorise;
use Blobora\Modules\Git\Infrastructure\ExecuteurGit;
use Blobora\Modules\Git\Service\ConsultationGit;

/**
 * Gestion Git — GIT-01, première version strictement en lecture seule.
 *
 * Le module est réservé aux environnements hors production par son manifeste.
 * Le noyau applique cette restriction avant d'enregistrer ses routes et services.
 */
final class Module extends ModuleAbstrait
{
    public function permissions(): array
    {
        return Permissions::toutes();
    }

    public function matrice(): array
    {
        return Permissions::matrice();
    }

    public function services(Container $conteneur): void
    {
        $conteneur->definir(ConfigurationGit::class, static fn (Container $c): ConfigurationGit => ConfigurationGit::charger());
        $conteneur->definir(DepotAutorise::class, static fn (Container $c): DepotAutorise => new DepotAutorise($c->get(ConfigurationGit::class)));
        $conteneur->definir(ExecuteurGit::class, static fn (Container $c): ExecuteurGit => new ExecuteurGit($c->get(ConfigurationGit::class)));
        $conteneur->definir(ConsultationGit::class, static fn (Container $c): ConsultationGit => new ConsultationGit(
            $c->get(ConfigurationGit::class),
            $c->get(DepotAutorise::class),
            $c->get(ExecuteurGit::class),
        ));
    }
}
