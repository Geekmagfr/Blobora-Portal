<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;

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
            'application' => 'portail-asso',
            'version' => Kernel::VERSION,
            'modules' => $this->modules->idsActifs(),
        ])->avecEntete('Cache-Control', 'no-store');
    }
}
