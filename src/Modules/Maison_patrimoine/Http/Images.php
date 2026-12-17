<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Fichier\Photo;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Service\FichierService;

/** Images du module : servies seulement si elles sont rattachées à la fiche de l'adresse (SPECIFICATION §15). */
final class Images
{
    public function __construct(private readonly FichierService $fichiers)
    {
    }

    /** @param list<Photo> $photos photos de la fiche de l'adresse */
    public function servir(Request $requete, array $photos, string $uuid, bool $miniature): Response
    {
        $fichier = $this->fichiers->parUuid($uuid);
        $rattachee = [] !== array_filter($photos, static fn (Photo $p): bool => $p->uuid === $uuid);
        if (null === $fichier || !$rattachee) {
            throw HttpException::introuvable();
        }
        $etag = '"'.substr($fichier->sha256, 0, 32).($miniature ? '-m' : '').'"';
        // Revalidée à chaque affichage : une photo retirée ou un droit perdu s'applique aussitôt.
        $cache = 'private, no-cache';
        if ($requete->entete('if-none-match') === $etag) {
            return (new Response('', 304))->avecEntete('ETag', $etag)->avecEntete('Cache-Control', $cache);
        }
        $contenu = @file_get_contents($this->fichiers->cheminAbsolu($fichier, $miniature));
        if (false === $contenu) {
            throw HttpException::introuvable();
        }

        return (new Response($contenu, 200))
            ->avecEntete('Content-Type', $fichier->typeMime)
            ->avecEntete('Content-Length', (string) \strlen($contenu))
            ->avecEntete('Content-Disposition', 'inline')
            ->avecEntete('Cache-Control', $cache)
            ->avecEntete('ETag', $etag);
    }
}
