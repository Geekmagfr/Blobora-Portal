<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\ConsultationPublique;
use PortailAsso\Modules\Stock\Infrastructure\CataloguePublicDepot;
use PortailAsso\Modules\Stock\Service\CataloguePublic;

/**
 * Pages publiques du stock (SPECIFICATION.md §18) : `/public/objets` et
 * `/public/objets/{code}`, et leurs photos. L'accès, le cache et le masquage
 * des cookies sont appliqués par ConsultationPubliqueMiddleware.
 */
final class PublicController
{
    public function __construct(
        private readonly Vues $vues,
        private readonly CataloguePublic $catalogue,
        private readonly ConsultationPublique $consultation,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $filtres = self::filtres($requete);
        $page = max(1, (int) $requete->query('page', '1'));
        [$fiches, $total] = $this->catalogue->liste($requete, $filtres, $page, CataloguePublicDepot::PAR_PAGE);
        $retenus = array_filter($filtres, static fn (string $v): bool => '' !== $v);

        return $this->vues->reponse('@stock/public/liste.html.twig', [
            'public' => $this->consultation->contexteGabarit($requete),
            'fiches' => $fiches,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / CataloguePublicDepot::PAR_PAGE)),
            'filtres' => $filtres,
            'requete_filtres' => http_build_query($retenus),
            'choix' => $this->catalogue->filtres(),
        ], $requete);
    }

    public function fiche(Request $requete, string $code): Response
    {
        $fiche = $this->catalogue->parCode($requete, $code);
        if (null === $fiche) {
            throw HttpException::introuvable();
        }

        return $this->vues->reponse('@stock/public/fiche.html.twig', [
            'public' => $this->consultation->contexteGabarit($requete),
            'fiche' => $fiche,
        ], $requete);
    }

    public function photo(Request $requete, string $code, string $uuid): Response
    {
        return $this->servir($code, $uuid, false);
    }

    public function miniature(Request $requete, string $code, string $uuid): Response
    {
        return $this->servir($code, $uuid, true);
    }

    /**
     * Filtres acceptés (famille, catégorie, destination, taille) : chaînes courtes, sinon ignorés.
     *
     * @return array<string, string>
     */
    public static function filtres(Request $requete): array
    {
        $filtres = [];
        foreach (['famille', 'categorie', 'destination', 'taille'] as $cle) {
            $valeur = $requete->query($cle, '');
            $filtres[$cle] = \is_string($valeur) && mb_strlen($valeur) <= 100 ? trim($valeur) : '';
        }

        return $filtres;
    }

    private function servir(string $code, string $uuid, bool $miniature): Response
    {
        $fichier = $this->catalogue->photo($code, $uuid);
        if (null === $fichier) {
            throw HttpException::introuvable();
        }
        $contenu = @file_get_contents($this->catalogue->cheminFichier($fichier, $miniature));
        if (false === $contenu) {
            throw HttpException::introuvable();
        }

        return (new Response($contenu, 200))
            ->avecEntete('Content-Type', $fichier->typeMime)
            ->avecEntete('Content-Length', (string) \strlen($contenu))
            ->avecEntete('Content-Disposition', 'inline; filename="'.$fichier->uuid.($miniature ? '_min' : '').'.'.('image/png' === $fichier->typeMime ? 'png' : 'jpg').'"')
            ->avecEntete('ETag', '"'.substr($fichier->sha256, 0, 32).($miniature ? '-m' : '').'"');
    }
}
