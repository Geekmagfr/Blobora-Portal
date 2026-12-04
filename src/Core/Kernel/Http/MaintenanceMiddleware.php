<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel\Http;

use Blobora\Core\Infrastructure\Persistence\Migrateur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\MiseAJour\Secours;
use Psr\Log\LoggerInterface;

/**
 * Le code a été mis à jour mais des migrations attendent (noyau ou module actif) :
 * le portail affiche une page « maintenance » au lieu de fonctionner sur une base
 * incomplète (ACCEPTANCE_TESTS 2.8). La mise à jour se fait par deploy.sh,
 * bin/console migrate, ou l'écran /mise-a-jour (administrateur, phase 3).
 *
 * Pendant une mise à jour lancée depuis l'interface (var/maintenance.json, ADR 0040), tout le
 * portail est en maintenance, sauf l'avancement de l'opération et sa page de progression
 * (navigateur de l'administrateur qui la conduit, reconnu par le cookie de l'opération).
 */
final class MaintenanceMiddleware implements MiddlewareInterface
{
    /** Chemins toujours servis : supervision du déploiement, écran de mise à jour. */
    private const EXCEPTIONS = ['/sante', '/mise-a-jour', '/mise-a-jour/environnement'];
    private const OPERATION = '/mise-a-jour/operation';
    private const PROGRESSION = '/admin/parametres/modules/mise-a-jour/';

    public function __construct(
        private readonly Migrateur $migrateur,
        private readonly Vues $vues,
        private readonly LoggerInterface $logger,
        private readonly ?string $fichierMaintenance = null,
    ) {
    }

    public function traiter(Request $requete, callable $suivant): Response
    {
        $chemin = $requete->chemin();
        if (self::OPERATION === $chemin || (str_starts_with($chemin, self::PROGRESSION) && '' !== (string) $requete->cookie(Secours::COOKIE_OPERATION, ''))) {
            return $suivant($requete);
        }
        $operation = null !== $this->fichierMaintenance ? Secours::lireJson($this->fichierMaintenance) : null;
        if (null !== $operation && '/sante' !== $chemin) {
            return $this->maintenance($requete, ['operation' => (string) ($operation['uuid'] ?? ''), 'secours' => Secours::CHEMIN]);
        }
        if (\in_array($chemin, self::EXCEPTIONS, true)) {
            return $suivant($requete);
        }
        $enAttente = $this->migrateur->enAttente();
        if ([] === $enAttente) {
            return $suivant($requete);
        }

        $this->logger->notice('Portail en maintenance : {nombre} migration(s) en attente.', ['nombre' => \count($enAttente)]);

        return $this->maintenance($requete, []);
    }

    /** @param array<string, string> $contexte */
    private function maintenance(Request $requete, array $contexte): Response
    {
        if ($requete->attendJson()) {
            $reponse = Response::json(['erreur' => ['code' => 'maintenance', 'message' => 'Mise à jour en cours.']], 503);
        } else {
            $reponse = $this->vues->reponse('erreur/maintenance.html.twig', $contexte, $requete, 503);
        }

        return $reponse->avecEntete('Retry-After', '300')->avecEntete('Cache-Control', 'no-store');
    }
}
