<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;

/**
 * robots.txt (environnements.md §6) : tout est permis en production, rien hors production,
 * en plus de l'en-tête X-Robots-Tag posé sur chaque réponse.
 */
final class RobotsController
{
    public function __construct(private readonly GardeEnvironnement $garde)
    {
    }

    public function index(Request $requete): Response
    {
        $regle = $this->garde->autorise(Effet::IndexationPublique) ? 'Disallow:' : 'Disallow: /';

        return Response::texte("User-agent: *\n".$regle."\n")->avecEntete('Cache-Control', 'public, max-age=3600');
    }
}
