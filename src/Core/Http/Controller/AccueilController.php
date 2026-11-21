<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Securite\PermissionsNoyau;
use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\ConservationDonnees;
use Psr\Log\LoggerInterface;

/**
 * Tableau de bord (SPECIFICATION.md §20) : le noyau affiche les widgets que
 * déclarent les modules actifs, selon les permissions de l'utilisateur. Un
 * widget dont les données ne peuvent être lues est remplacé par un message ;
 * les autres s'affichent.
 */
final class AccueilController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ModuleRegistry $modules,
        private readonly Policy $policy,
        private readonly Container $conteneur,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function index(Request $requete): Response
    {
        $utilisateur = $this->utilisateur($requete);
        $blocs = [];
        foreach ($this->modules->widgets($this->conteneur) as $widget) {
            if (null !== $widget->permission() && !$this->policy->autorise($utilisateur, $widget->permission())) {
                continue;
            }
            try {
                $blocs[] = ['id' => $widget->id(), 'titre' => $widget->titre(), 'gabarit' => $widget->gabarit(), 'donnees' => $widget->donnees($utilisateur), 'erreur' => false];
            } catch (\Throwable $e) {
                $this->logger->error('Widget {widget} en erreur : {message}', ['widget' => $widget->id(), 'message' => $e->getMessage(), 'exception' => $e]);
                $blocs[] = ['id' => $widget->id(), 'titre' => $widget->titre(), 'gabarit' => null, 'donnees' => [], 'erreur' => true];
            }
        }

        return $this->vues->reponse('accueil.html.twig', [
            'widgets' => $blocs,
            'menu' => $this->modules->menu(),
            'aucun_module' => [] === $this->modules->actifs(),
            // Rappel RGPD des gestionnaires : tiers dont la durée de conservation est écoulée (§21).
            'a_anonymiser' => $this->policy->autorise($utilisateur, PermissionsNoyau::TIERS_ANONYMISER)
                ? $this->conteneur->get(ConservationDonnees::class)->nombreAAnonymiser(new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) : 0,
        ], $requete);
    }
}
