<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Service\FichierService;

/**
 * Sert les images stockées hors racine web (ACCEPTANCE_TESTS 4.6).
 * Fichier public (logo) : à tous. Sinon : utilisateurs connectés seulement,
 * les modules pouvant restreindre davantage en phase 6. Un fichier non
 * accessible répond 403 ; un identifiant inconnu, 404 (l'UUID aléatoire ne se
 * devine pas : distinguer les deux ne révèle rien d'exploitable).
 */
final class MediaController extends ControleurAbstrait
{
    public function __construct(private readonly FichierService $fichiers)
    {
    }

    public function original(Request $requete, string $uuid): Response
    {
        return $this->servir($requete, $uuid, false);
    }

    public function miniature(Request $requete, string $uuid): Response
    {
        return $this->servir($requete, $uuid, true);
    }

    private function servir(Request $requete, string $uuid, bool $miniature): Response
    {
        $fichier = $this->fichiers->parUuid($uuid);
        if (null === $fichier) {
            throw HttpException::introuvable();
        }
        if (!$fichier->public && !$this->contexte($requete)->estConnecte()) {
            throw HttpException::interdit();
        }
        $chemin = $this->fichiers->cheminAbsolu($fichier, $miniature);
        $etag = '"'.substr($fichier->sha256, 0, 32).($miniature ? '-m' : '').'"';
        $cache = ($fichier->public ? 'public' : 'private').', max-age=31536000, immutable';
        if ($requete->entete('if-none-match') === $etag) {
            return (new Response('', 304))->avecEntete('ETag', $etag)->avecEntete('Cache-Control', $cache);
        }
        $contenu = @file_get_contents($chemin);
        if (false === $contenu) {
            throw HttpException::introuvable();
        }

        return (new Response($contenu, 200))
            ->avecEntete('Content-Type', $fichier->typeMime)
            ->avecEntete('Content-Length', (string) \strlen($contenu))
            ->avecEntete('Content-Disposition', 'inline; filename="'.$fichier->uuid.($miniature ? '_min' : '').'.'.('image/png' === $fichier->typeMime ? 'png' : 'jpg').'"')
            ->avecEntete('Cache-Control', $cache)
            ->avecEntete('ETag', $etag);
    }
}
