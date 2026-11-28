<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\Navigation;

/**
 * Page Administration (ADR 0026) : tout ce qui configure le portail, regroupé
 * par section, hors du menu de tous les jours. Chaque carte n'apparaît qu'avec
 * sa permission ; qui n'en a aucune reçoit un refus.
 */
final class AdministrationController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly Navigation $navigation,
    ) {
    }

    public function index(Request $requete): Response
    {
        $sections = $this->navigation->administration($this->utilisateur($requete));
        if ([] === $sections) {
            throw HttpException::interdit();
        }

        return $this->vues->reponse('admin/index.html.twig', ['sections' => $sections], $requete);
    }
}
