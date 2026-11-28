<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Securite\PermissionsNoyau;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\CatalogueDepot;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\Kernel\Module\Urgence;

/** « À faire » de l'administrateur (modules.md §8) : mises à jour annoncées pour le noyau et les modules installés. */
final class AFaireMisesAJour implements AFaireInterface
{
    public function __construct(
        private readonly CatalogueDepot $catalogue,
        private readonly ModuleRegistry $modules,
    ) {
    }

    public function id(): string
    {
        return 'core.mises_a_jour';
    }

    public function permission(): string
    {
        return PermissionsNoyau::MODULES_GERER;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        $versions = $this->catalogue->versions();
        if ([] === $versions) {
            return [];
        }
        $nombre = null === VerificationVersions::miseAJour($versions, 'core', Kernel::VERSION) ? 0 : 1;
        foreach ($this->modules->disponibles() as $id => $module) {
            $nombre += null === VerificationVersions::miseAJour($versions, $id, $module->version()) ? 0 : 1;
        }

        return 0 === $nombre ? [] : [new ElementAFaire(Urgence::Information, 'core.a_faire.etiquettes.mises_a_jour', 'core.catalogue.a_faire', ['nombre' => $nombre], '/admin/parametres/modules?filtre=mises_a_jour', 'core.a_faire.actions.voir')];
    }
}
