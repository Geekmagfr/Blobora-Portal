<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Identite;

use Nyholm\Psr7\Factory\Psr17Factory;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Conversion entre les requêtes et réponses du portail et les messages PSR-7 de league/oauth2-server, limitée aux routes OAuth. */
final class PasserellePsr7
{
    private readonly Psr17Factory $fabrique;

    public function __construct()
    {
        $this->fabrique = new Psr17Factory();
    }

    public function versPsr(Request $requete, string $origine): ServerRequestInterface
    {
        $requeteQuery = http_build_query($requete->toutQuery());
        $psr = $this->fabrique->createServerRequest($requete->methode(), $origine.$requete->chemin().('' !== $requeteQuery ? '?'.$requeteQuery : ''))
            ->withQueryParams($requete->toutQuery())
            ->withParsedBody($requete->toutPost());
        foreach ($requete->entetes() as $nom => $valeur) {
            $psr = $psr->withHeader($nom, $valeur);
        }
        // Apache (CGI/FPM) ne transmet l'en-tête Authorization que par cette variable (public/.htaccess).
        $autorisation = $requete->serveur('HTTP_AUTHORIZATION') ?? $requete->serveur('REDIRECT_HTTP_AUTHORIZATION');
        if (!$psr->hasHeader('authorization') && \is_string($autorisation) && '' !== $autorisation) {
            $psr = $psr->withHeader('authorization', $autorisation);
        }

        return $psr;
    }

    public function reponse(): ResponseInterface
    {
        return $this->fabrique->createResponse();
    }

    public function depuisPsr(ResponseInterface $psr): Response
    {
        $reponse = new Response((string) $psr->getBody(), $psr->getStatusCode());
        foreach ($psr->getHeaders() as $nom => $valeurs) {
            $reponse->avecEntete((string) $nom, implode(', ', $valeurs));
        }

        return $reponse;
    }
}
