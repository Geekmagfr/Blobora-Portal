<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Http;

use PortailAsso\Core\Infrastructure\Persistence\Migrateur;
use PortailAsso\Core\Kernel\Vues;
use Psr\Log\LoggerInterface;

/**
 * Le code a été mis à jour mais des migrations attendent (noyau ou module actif) :
 * le portail affiche une page « maintenance » au lieu de fonctionner sur une base
 * incomplète (ACCEPTANCE_TESTS 2.8). La mise à jour se fait par deploy.sh,
 * bin/console migrate, ou l'écran /mise-a-jour (administrateur, phase 3).
 */
final class MaintenanceMiddleware implements MiddlewareInterface
{
    /** Chemins toujours servis : supervision du déploiement, écran de mise à jour. */
    private const EXCEPTIONS = ['/sante', '/mise-a-jour'];

    public function __construct(
        private readonly Migrateur $migrateur,
        private readonly Vues $vues,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function traiter(Request $requete, callable $suivant): Response
    {
        if (\in_array($requete->chemin(), self::EXCEPTIONS, true)) {
            return $suivant($requete);
        }
        $enAttente = $this->migrateur->enAttente();
        if ([] === $enAttente) {
            return $suivant($requete);
        }

        $this->logger->notice('Portail en maintenance : {nombre} migration(s) en attente.', ['nombre' => \count($enAttente)]);
        if ($requete->attendJson()) {
            $reponse = Response::json(['erreur' => ['code' => 'maintenance', 'message' => 'Mise à jour en cours.']], 503);
        } else {
            $reponse = $this->vues->reponse('erreur/maintenance.html.twig', [], $requete, 503);
        }

        return $reponse->avecEntete('Retry-After', '300')->avecEntete('Cache-Control', 'no-store');
    }
}
