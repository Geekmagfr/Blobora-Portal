<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Http;

use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\ConsultationPublique;
use Blobora\Core\Service\FichierService;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\RegroupementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\ValeurDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;
use Blobora\Modules\Vestiaire_enfants\Service\CataloguePublic;
use Blobora\Modules\Vestiaire_enfants\Service\GestionPrets;
use Blobora\Modules\Vestiaire_enfants\Service\GestionRegroupements;
use Blobora\Modules\Vestiaire_enfants\Service\GestionVetements;

/**
 * Garde-robe publique (SPECIFICATION §4.6) : fiches minimales des vêtements actifs,
 * ensembles et lots actifs, selon ce que l'administrateur publie. L'accès, le cache
 * et le masquage des cookies sont appliqués par ConsultationPubliqueMiddleware.
 */
final class PublicController
{
    public function __construct(
        private readonly Vues $vues,
        private readonly CataloguePublic $catalogue,
        private readonly ConsultationPublique $consultation,
        private readonly VetementDepot $vetements,
        private readonly RegroupementDepot $regroupements,
        private readonly ValeurDepot $valeurs,
        private readonly PhotoService $photos,
        private readonly FichierService $fichiers,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $contenus = $this->catalogue->contenus();
        if (!\in_array(true, $contenus, true)) {
            throw HttpException::introuvable();
        }
        $filtres = [];
        foreach (['q', 'categorie', 'taille', 'couleur'] as $cle) {
            $valeur = $requete->query($cle, '');
            $filtres[$cle] = \is_string($valeur) ? mb_substr(trim($valeur), 0, 100) : '';
        }
        $resultat = $contenus['vetements'] ? $this->vetements->rechercher($filtres + ['public' => true], max(1, (int) $requete->query('page', '1')), GestionPrets::aujourdhui())
            : ['elements' => [], 'total' => 0, 'page' => 1, 'pages' => 1];

        return $this->vues->reponse('@vestiaire_enfants/public/liste.html.twig', [
            'public' => $this->consultation->contexteGabarit($requete),
            'contenus' => $contenus,
            'fiches' => array_map($this->catalogue->fiche(...), $resultat['elements']),
            'total' => $resultat['total'],
            'page' => $resultat['page'],
            'pages' => $resultat['pages'],
            'filtres' => $filtres,
            'requete_filtres' => http_build_query(array_filter($filtres, static fn (string $v): bool => '' !== $v)),
            'listes' => ['categorie' => $this->valeurs->deLaListe('categorie', true), 'taille' => $this->valeurs->deLaListe('taille', true), 'couleur' => $this->valeurs->deLaListe('couleur', true)],
        ], $requete);
    }

    public function fiche(Request $requete, string $code): Response
    {
        $v = $this->vetements->parCode($code);
        if (null === $v || 'actif' !== $v['statut'] || !$this->catalogue->publie('vetements')) {
            throw HttpException::introuvable();
        }

        return $this->vues->reponse('@vestiaire_enfants/public/fiche.html.twig', [
            'public' => $this->consultation->contexteGabarit($requete),
            'fiche' => $this->catalogue->fiche($v),
        ], $requete);
    }

    public function regroupements(Request $requete, string $type): Response
    {
        $t = TypeRegroupement::depuisChemin($type);
        if (!$this->catalogue->publie($type)) {
            throw HttpException::introuvable();
        }
        $liste = $this->regroupements->liste($t);

        return $this->vues->reponse('@vestiaire_enfants/public/regroupements.html.twig', [
            'public' => $this->consultation->contexteGabarit($requete),
            'type' => $t->value,
            'regroupements' => $liste,
            'miniatures' => $this->photos->principales(GestionRegroupements::TYPE, array_map(static fn (array $g): int => (int) $g['id'], $liste)),
        ], $requete);
    }

    public function regroupement(Request $requete, string $type, string $code): Response
    {
        $t = TypeRegroupement::depuisChemin($type);
        $g = $this->regroupements->parCode($code, $t);
        if (null === $g || 'actif' !== $g['statut'] || !$this->catalogue->publie($type)) {
            throw HttpException::introuvable();
        }

        return $this->vues->reponse('@vestiaire_enfants/public/regroupement.html.twig', [
            'public' => $this->consultation->contexteGabarit($requete),
            'type' => $t->value,
            'g' => $g,
            'photo' => $this->photos->principales(GestionRegroupements::TYPE, [(int) $g['id']])[(int) $g['id']] ?? null,
            // Les vêtements actifs seulement, et seulement si les vêtements sont publiés.
            'fiches' => $this->catalogue->publie('vetements') ? array_map($this->catalogue->fiche(...), $this->vetements->duRegroupement((int) $g['id'], true)) : [],
        ], $requete);
    }

    public function photoVetement(Request $requete, string $code): Response
    {
        return $this->servirVetement($code, false);
    }

    public function miniatureVetement(Request $requete, string $code): Response
    {
        return $this->servirVetement($code, true);
    }

    public function photoRegroupement(Request $requete, string $type, string $code): Response
    {
        return $this->servirRegroupement($type, $code, false);
    }

    public function miniatureRegroupement(Request $requete, string $type, string $code): Response
    {
        return $this->servirRegroupement($type, $code, true);
    }

    /** Photo d'un vêtement actif, si les vêtements sont publiés. */
    private function servirVetement(string $code, bool $miniature): Response
    {
        $v = $this->vetements->parCode($code);
        if (null === $v || 'actif' !== $v['statut'] || !$this->catalogue->publie('vetements')) {
            throw HttpException::introuvable();
        }

        return $this->servir(GestionVetements::TYPE, (int) $v['id'], $miniature);
    }

    /** Photo d'un ensemble ou d'un lot actif, s'il est publié. */
    private function servirRegroupement(string $type, string $code, bool $miniature): Response
    {
        $g = $this->regroupements->parCode($code, TypeRegroupement::depuisChemin($type));
        if (null === $g || 'actif' !== $g['statut'] || !$this->catalogue->publie($type)) {
            throw HttpException::introuvable();
        }

        return $this->servir(GestionRegroupements::TYPE, (int) $g['id'], $miniature);
    }

    private function servir(string $entiteType, int $id, bool $miniature): Response
    {
        $uuid = $this->photos->principales($entiteType, [$id])[$id] ?? null;
        $fichier = null === $uuid ? null : $this->fichiers->parUuid($uuid);
        $contenu = null === $fichier ? false : @file_get_contents($this->fichiers->cheminAbsolu($fichier, $miniature));
        if (null === $fichier || false === $contenu) {
            throw HttpException::introuvable();
        }

        return (new Response($contenu, 200))->avecEntete('Content-Type', $fichier->typeMime)->avecEntete('Content-Length', (string) \strlen($contenu));
    }
}
