<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\ContexteSession;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\ConsultationPublique;
use Blobora\Core\Service\FichierService;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Permissions;
use Blobora\Modules\Coffre_jouets\Service\CatalogueCoffre;
use Blobora\Modules\Coffre_jouets\Service\GestionJouets;

/**
 * Consultation publique minimale (SPECIFICATION §4.8). L'accès, le cache et `noindex` sont
 * appliqués par ConsultationPubliqueMiddleware ; le lien court `/cj/j/{code}` oriente vers
 * la fiche interne (compte connecté), la fiche publique (jouet publié) ou la connexion.
 */
final class PublicController
{
    public function __construct(
        private readonly Vues $vues,
        private readonly CatalogueCoffre $catalogue,
        private readonly ConsultationPublique $consultation,
        private readonly JouetDepot $jouets,
        private readonly PhotoService $photos,
        private readonly FichierService $fichiers,
        private readonly Policy $policy,
    ) {
    }

    public function liste(Request $requete): Response
    {
        if (!$this->catalogue->publie()) {
            throw HttpException::introuvable();
        }
        $page = max(1, (int) $requete->query('page', '1'));
        $total = $this->jouets->nombrePublics();

        return $this->vues->reponse('@coffre_jouets/public/liste.html.twig', [
            'public' => $this->consultation->contexteGabarit($requete),
            'fiches' => array_map($this->catalogue->fiche(...), $this->jouets->publics($page)),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / JouetDepot::PAR_PAGE)),
        ], $requete);
    }

    public function fiche(Request $requete, string $code): Response
    {
        $j = $this->jouets->parCode($code);
        if (null === $j || !$this->catalogue->visible($j)) {
            throw HttpException::introuvable();
        }

        return $this->vues->reponse('@coffre_jouets/public/fiche.html.twig', [
            'public' => $this->consultation->contexteGabarit($requete),
            'fiche' => $this->catalogue->fiche($j),
        ], $requete);
    }

    public function photo(Request $requete, string $code): Response
    {
        $j = $this->jouets->parCode($code);
        if (null === $j || !$this->catalogue->visible($j)) {
            throw HttpException::introuvable();
        }
        $id = (int) $j['id'];
        $uuid = $this->photos->principales(GestionJouets::TYPE, [$id])[$id] ?? null;
        $fichier = null === $uuid ? null : $this->fichiers->parUuid($uuid);
        $contenu = null === $fichier ? false : @file_get_contents($this->fichiers->cheminAbsolu($fichier, false));
        if (null === $fichier || false === $contenu) {
            throw HttpException::introuvable();
        }

        return (new Response($contenu, 200))->avecEntete('Content-Type', $fichier->typeMime)->avecEntete('Content-Length', (string) \strlen($contenu));
    }

    /** Lien court stable (QR code) : la page décide selon la connexion et la consultation publique. */
    public function court(Request $requete, string $code): Response
    {
        $j = $this->jouets->parCode($code) ?? throw HttpException::introuvable();
        $contexte = $requete->attribut(ContexteSession::ATTRIBUT);
        $utilisateur = $contexte instanceof ContexteSession ? $contexte->utilisateur() : null;
        $fiche = '/coffre-jouets/jouets/'.$j['code'];
        if (null !== $utilisateur && $this->policy->autorise($utilisateur, Permissions::CONSULTER)) {
            return Response::redirection($fiche, 302);
        }
        if ($this->consultation->actif() && $this->catalogue->visible($j)) {
            return Response::redirection('/public/coffre-jouets/'.$j['code'], 302);
        }

        return Response::redirection('/connexion?retour='.rawurlencode($fiche), 302)->avecEntete('Cache-Control', 'no-store');
    }
}
