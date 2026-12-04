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

/**
 * « À faire » de l'administrateur (modules.md §8) : mises à jour annoncées pour le noyau et les modules
 * installés, et versions installées retirées par le catalogue (catalogue-blobora.md §6.4).
 */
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
        $installes = ['core' => Kernel::VERSION];
        foreach ($this->modules->disponibles() as $id => $module) {
            $installes[$id] = $module->version();
        }
        $nombre = 0;
        foreach ($installes as $id => $version) {
            $nombre += null === VerificationVersions::miseAJour($versions, $id, $version) ? 0 : 1;
        }
        $elements = [];
        $retirees = VerificationVersions::retirees($versions, $installes);
        if ([] !== $retirees) {
            $elements[] = new ElementAFaire(Urgence::Attention, 'core.a_faire.etiquettes.mises_a_jour', 'core.catalogue.retiree_a_faire',
                ['liste' => implode(', ', array_map(static fn (string $id, array $r): string => $id.' '.$r['version'], array_keys($retirees), $retirees))],
                '/admin/maintenance#versions-retirees', 'core.a_faire.actions.voir');
        }
        if (0 !== $nombre) {
            $elements[] = new ElementAFaire(Urgence::Information, 'core.a_faire.etiquettes.mises_a_jour', 'core.catalogue.a_faire', ['nombre' => $nombre], '/admin/parametres/modules?filtre=mises_a_jour', 'core.a_faire.actions.voir');
        }

        return $elements;
    }
}
