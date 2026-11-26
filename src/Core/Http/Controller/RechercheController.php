<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Module\ResultatRecherche;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\Navigation;
use Psr\Log\LoggerInterface;

/**
 * Recherche globale de l'en-tête (ADR 0026) : chaque source que l'utilisateur
 * a le droit d'interroger répond avec quelques fiches. Un code complet
 * (VELO-000015) qui désigne une seule fiche y conduit directement.
 */
final class RechercheController extends ControleurAbstrait
{
    private const PAR_SOURCE = 8;

    private const LONGUEUR_MAX = 100;

    public function __construct(
        private readonly Vues $vues,
        private readonly Navigation $navigation,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function index(Request $requete): Response
    {
        $utilisateur = $this->utilisateur($requete);
        $sources = $this->navigation->sourcesRecherche($utilisateur);
        if ([] === $sources) {
            throw HttpException::interdit();
        }
        $brut = $requete->query('q');
        $texte = \is_string($brut) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $brut) ?? ''), 0, self::LONGUEUR_MAX) : '';
        $groupes = [];
        $exacts = [];
        $erreur = false;
        if (mb_strlen($texte) >= 2) {
            foreach ($sources as $source) {
                try {
                    $resultats = $source->rechercher($texte, $utilisateur, self::PAR_SOURCE);
                } catch (\Throwable $e) {
                    $this->logger->error('Recherche {source} en erreur : {message}', ['source' => $source->id(), 'message' => $e->getMessage(), 'exception' => $e]);
                    $erreur = true;
                    continue;
                }
                if ([] !== $resultats) {
                    $groupes[] = ['titre' => $source->titre(), 'resultats' => $resultats];
                    array_push($exacts, ...array_filter($resultats, static fn (ResultatRecherche $r): bool => $r->exact));
                }
            }
            if (1 === \count($exacts) && !$erreur) {
                return Response::redirection($exacts[0]->url, 303);
            }
        }

        return $this->vues->reponse('recherche.html.twig', ['texte' => $texte, 'groupes' => $groupes, 'trop_court' => '' !== $texte && mb_strlen($texte) < 2, 'erreur' => $erreur], $requete);
    }
}
