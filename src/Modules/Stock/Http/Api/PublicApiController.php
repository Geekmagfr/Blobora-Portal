<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http\Api;

use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Modules\Stock\Http\PublicController;
use PortailAsso\Modules\Stock\Infrastructure\CataloguePublicDepot;
use PortailAsso\Modules\Stock\Service\CataloguePublic;

/**
 * API publique en lecture seule (ARCHITECTURE.md §9, API.md) : mêmes règles de
 * masquage que les pages publiques. Pagination `?page=&par_page=`, en-têtes
 * `X-Total-Count` et `Link`.
 */
final class PublicApiController
{
    public function __construct(private readonly CataloguePublic $catalogue)
    {
    }

    public function objets(Request $requete): Response
    {
        $page = max(1, (int) $requete->query('page', '1'));
        $parPage = max(1, min(CataloguePublicDepot::PAR_PAGE_MAX, (int) $requete->query('par_page', (string) CataloguePublicDepot::PAR_PAGE)));
        $filtres = PublicController::filtres($requete);
        [$fiches, $total] = $this->catalogue->liste($requete, $filtres, $page, $parPage);
        $pages = max(1, (int) ceil($total / $parPage));

        $reponse = Response::json([
            'donnees' => $fiches,
            'pagination' => ['page' => $page, 'par_page' => $parPage, 'total' => $total, 'pages' => $pages],
        ])->avecEntete('X-Total-Count', (string) $total);
        $liens = [];
        $base = array_filter($filtres, static fn (string $v): bool => '' !== $v) + ['par_page' => $parPage];
        foreach (['first' => 1, 'prev' => $page - 1, 'next' => $page + 1, 'last' => $pages] as $rel => $numero) {
            if ($numero >= 1 && $numero <= $pages && ('prev' !== $rel || $page > 1) && ('next' !== $rel || $page < $pages)) {
                $liens[] = '</api/v1/public/objets?'.http_build_query($base + ['page' => $numero]).'>; rel="'.$rel.'"';
            }
        }

        return $reponse->avecEntete('Link', implode(', ', $liens));
    }

    public function objet(Request $requete, string $code): Response
    {
        $fiche = $this->catalogue->parCode($requete, $code);
        if (null === $fiche) {
            throw HttpException::introuvable();
        }

        return Response::json(['donnees' => $fiche]);
    }

    public function categories(Request $requete): Response
    {
        $choix = $this->catalogue->filtres();
        $destinations = [];
        foreach ($choix['destinations'] as $code => $libelle) {
            $destinations[] = ['code' => $code, 'libelle' => $libelle];
        }

        return Response::json(['donnees' => [
            'categories' => $choix['categories'],
            'destinations' => $destinations,
            'tailles' => $choix['tailles'],
        ]]);
    }
}
