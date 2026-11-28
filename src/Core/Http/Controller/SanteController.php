<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleRegistry;

/**
 * Point de contrôle minimal pour le déploiement : version et modules actifs.
 * Ne révèle ni configuration ni état de la base (SECURITY.md §9).
 */
final class SanteController
{
    public function __construct(private readonly ModuleRegistry $modules)
    {
    }

    public function index(Request $requete): Response
    {
        return Response::json([
            'application' => 'blobora',
            'version' => Kernel::VERSION,
            'modules' => $this->modules->idsActifs(),
        ])->avecEntete('Cache-Control', 'no-store');
    }
}
