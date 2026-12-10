<?php

declare(strict_types=1);

namespace Blobora\Modules\Cloud\Http;

use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;

/** Page de maquette Hello World et parcours Mode Autoradio (CLD-02). */
final class CloudController extends ControleurAbstrait
{
    public function __construct(private readonly Vues $vues)
    {
    }

    public function accueil(Request $requete): Response
    {
        return $this->vues->reponse('@cloud/accueil.html.twig', [], $requete);
    }
}
