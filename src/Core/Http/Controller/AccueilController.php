<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Kernel\Vues;

/**
 * Page d'accueil provisoire du socle. Elle deviendra la page de connexion
 * (phase 3) puis le tableau de bord.
 */
final class AccueilController
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ModuleRegistry $modules,
    ) {
    }

    public function index(Request $requete): Response
    {
        return $this->vues->reponse('accueil.html.twig', [
            'modules' => array_map(
                static fn ($m): array => ['id' => $m->id(), 'libelle' => $m->libelle(), 'version' => $m->version()],
                $this->modules->actifs(),
            ),
            'menu' => $this->modules->menu(),
        ], $requete);
    }
}
