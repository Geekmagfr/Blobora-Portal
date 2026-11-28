<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\GestionModules;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Core\Service\PresentationModules;

/**
 * Page Paramètres → Modules, façon « Extensions » de Paheko (docs/specifications/modules.md §5 à §7) :
 * une carte par module, et l'activation ou la désactivation d'un module avec ses dépendances.
 * Chaque changement passe par une page de confirmation qui en montre les conséquences ;
 * tout fonctionne sans JavaScript.
 */
final class ModulesController extends ControleurAbstrait
{
    private const FILTRES = ['tous', 'actifs', 'inactifs'];
    private const PAGE = '/admin/parametres/modules';

    public function __construct(
        private readonly Vues $vues,
        private readonly Kernel $kernel,
        private readonly GestionModules $gestionModules,
        private readonly PresentationModules $presentation,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $filtre = \is_string($requete->query('filtre')) && \in_array($requete->query('filtre'), self::FILTRES, true) ? $requete->query('filtre') : 'tous';
        $cartes = $this->presentation->cartes($this->utilisateur($requete));
        $compteurs = [
            'tous' => \count($cartes),
            'actifs' => \count(array_filter($cartes, static fn (array $c): bool => $c['actif'])),
            'inactifs' => \count(array_filter($cartes, static fn (array $c): bool => !$c['actif'])),
        ];
        $visibles = array_values(array_filter($cartes, static fn (array $c): bool => 'tous' === $filtre || ('actifs' === $filtre) === $c['actif']));

        return $this->vues->reponse('admin/parametres/modules.html.twig', [
            'page' => 'modules',
            'cartes' => $visibles,
            'filtre' => $filtre,
            'compteurs' => $compteurs,
            'noyau' => ['version' => Kernel::VERSION],
        ], $requete);
    }

    /** Confirmation d'activation : dépendances à activer en même temps, mise à jour éventuelle. */
    public function confirmerActivation(Request $requete, string $id): Response
    {
        $carte = $this->carte($requete, $id);
        if ($carte['actif']) {
            return Response::redirection(self::PAGE, 303);
        }
        try {
            $dependances = $this->presentation->dependancesAActiver($id);
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::PAGE, $e->cleMessage, 'erreur');
        }

        return $this->vues->reponse('admin/parametres/modules_confirmer.html.twig', [
            'page' => 'modules',
            'action' => 'activer',
            'carte' => $carte,
            'avec' => array_map(fn (string $d): array => $this->carte($requete, $d), $dependances),
            'migrations' => $this->gestionModules->ontDesMigrations([$id, ...$dependances]),
            'consequences' => null,
        ], $requete);
    }

    public function activer(Request $requete, string $id): Response
    {
        $carte = $this->carte($requete, $id);
        if (!$carte['disponible']) {
            return $this->rediriger($requete, self::PAGE, 'core.modules.erreurs.indisponible', 'erreur');
        }
        try {
            $avec = $this->presentation->dependancesAActiver($id);
            $nouveaux = $this->gestionModules->definirActifs([...$this->kernel->modules()->idsActifs(), $id, ...$avec], $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::PAGE, $e->cleMessage, 'erreur');
        }
        if ($this->gestionModules->ontDesMigrations($nouveaux)) {
            return $this->rediriger($requete, '/mise-a-jour', 'core.modules.messages.mise_a_jour');
        }

        return $this->rediriger($requete, self::PAGE, 'core.modules.messages.active', 'succes', ['nombre' => \count($nouveaux)]);
    }

    /** Confirmation de désactivation : modules dépendants désactivés aussi, et tout ce qui disparaît (§7.2). */
    public function confirmerDesactivation(Request $requete, string $id): Response
    {
        $carte = $this->carte($requete, $id);
        if (!$carte['actif']) {
            return Response::redirection(self::PAGE, 303);
        }
        if (!$carte['desactivable']) {
            return $this->rediriger($requete, self::PAGE, 'core.modules.erreurs.non_desactivable', 'erreur');
        }
        $consequences = $this->presentation->consequencesDesactivation($id);

        return $this->vues->reponse('admin/parametres/modules_confirmer.html.twig', [
            'page' => 'modules',
            'action' => 'desactiver',
            'carte' => $carte,
            'avec' => array_map(fn (string $d): array => $this->carte($requete, $d), $consequences['dependants']),
            'migrations' => false,
            'consequences' => $consequences,
        ], $requete);
    }

    public function desactiver(Request $requete, string $id): Response
    {
        $carte = $this->carte($requete, $id);
        if (!$carte['desactivable']) {
            return $this->rediriger($requete, self::PAGE, 'core.modules.erreurs.non_desactivable', 'erreur');
        }
        $retires = [$id, ...$this->presentation->dependantsActifs($id)];
        try {
            $this->gestionModules->definirActifs(array_values(array_diff($this->kernel->modules()->idsActifs(), $retires)), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::PAGE, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, self::PAGE, 'core.modules.messages.desactive', 'succes', ['nombre' => \count($retires)]);
    }

    /** @return array<string, mixed> */
    private function carte(Request $requete, string $id): array
    {
        return $this->presentation->carteDe($id, $this->utilisateur($requete)) ?? throw HttpException::introuvable();
    }
}
