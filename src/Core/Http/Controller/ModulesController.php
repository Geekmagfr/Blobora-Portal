<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Infrastructure\Persistence\AuteursConfianceDepot;
use PortailAsso\Core\Infrastructure\Persistence\EtatModulesDepot;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\GestionModules;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Core\Service\PresentationModules;
use PortailAsso\Core\Service\Reauthentification;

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
        private readonly EtatModulesDepot $etats,
        private readonly AuteursConfianceDepot $auteurs,
        private readonly Reauthentification $reauthentification,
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
        if ($carte['a_accepter']) {
            return Response::redirection('/admin/parametres/modules/'.$id.'/accepter', 303);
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
        if ($carte['a_accepter']) {
            return Response::redirection('/admin/parametres/modules/'.$id.'/accepter', 303);
        }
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

    /** Panneau Détails (§6) : page complète, ou fragment pour la boîte de dialogue (`?fragment=1`). */
    public function details(Request $requete, string $id): Response
    {
        $details = $this->presentation->details($id, $this->utilisateur($requete)) ?? throw HttpException::introuvable();
        $fragment = '1' === $requete->query('fragment');

        return $this->vues->reponse($fragment ? 'admin/parametres/_module_details.html.twig' : 'admin/parametres/module_details.html.twig', [
            'page' => 'modules',
            'm' => $details,
        ], $requete);
    }

    /** Acceptation d'un module d'un autre auteur (§4.1) : avertissement, confiance, case à cocher et mot de passe. */
    public function confirmerAcceptation(Request $requete, string $id, ?string $erreur = null, int $statut = 200): Response
    {
        $carte = $this->carte($requete, $id);
        if (!$carte['a_accepter']) {
            return Response::redirection(self::PAGE, 303);
        }

        return $this->vues->reponse('admin/parametres/modules_accepter.html.twig', [
            'page' => 'modules',
            'carte' => $carte,
            'erreur' => $erreur,
        ], $requete, $statut);
    }

    public function accepter(Request $requete, string $id): Response
    {
        $carte = $this->carte($requete, $id);
        if (!$carte['a_accepter']) {
            return Response::redirection(self::PAGE, 303);
        }
        $utilisateur = $this->utilisateur($requete);
        if ('1' !== $requete->post('comprends')) {
            return $this->confirmerAcceptation($requete, $id, 'core.modules.accepter.erreurs.case', 422);
        }
        $motDePasse = \is_string($requete->post('mot_de_passe')) ? $requete->post('mot_de_passe') : '';
        if (!$this->reauthentification->verifier($utilisateur, $motDePasse, (string) $requete->serveur('REMOTE_ADDR', '0.0.0.0'))) {
            return $this->confirmerAcceptation($requete, $id, 'core.modules.accepter.erreurs.mot_de_passe', 422);
        }
        $this->etats->accepterTiers($id, (string) $carte['version'], $utilisateur);

        // Le module sera chargé à la requête suivante : la confirmation d'activation habituelle prend le relais.
        return $this->rediriger($requete, '/admin/parametres/modules/'.$id.'/activer', 'core.modules.accepter.accepte');
    }

    /**
     * Actions par lot (§7.4) : une seule confirmation qui réunit les conséquences. Les modules tiers
     * pas encore acceptés sont écartés du lot : ils s'acceptent un par un.
     */
    public function confirmerLot(Request $requete): Response
    {
        [$action, $ids, $ecartes] = $this->lot($requete, (array) ($requete->query('ids') ?? []), $requete->query('action'));
        if ([] === $ids) {
            return $this->rediriger($requete, self::PAGE, 'core.modules.lot.erreurs.vide', 'erreur');
        }
        if ('activer' === $action) {
            $avec = [];
            foreach ($ids as $id) {
                try {
                    $avec = [...$avec, ...$this->presentation->dependancesAActiver($id)];
                } catch (OperationRefusee $e) {
                    return $this->rediriger($requete, self::PAGE, $e->cleMessage, 'erreur');
                }
            }
            $avec = array_values(array_diff(array_unique($avec), $ids));
            $consequences = null;
            $migrations = $this->gestionModules->ontDesMigrations([...$ids, ...$avec]);
        } else {
            $avec = [];
            $consequences = ['espaces' => [], 'actions' => [], 'taches' => [], 'publications' => [], 'evenements' => [], 'accueil' => false];
            foreach ($ids as $id) {
                $une = $this->presentation->consequencesDesactivation($id);
                $avec = [...$avec, ...$une['dependants']];
                foreach (['espaces', 'actions', 'taches', 'publications', 'evenements'] as $cle) {
                    $consequences[$cle] = array_values(array_unique([...$consequences[$cle], ...$une[$cle]]));
                }
                $consequences['accueil'] = $consequences['accueil'] || $une['accueil'];
            }
            $avec = array_values(array_diff(array_unique($avec), $ids));
            $migrations = false;
        }

        return $this->vues->reponse('admin/parametres/modules_lot.html.twig', [
            'page' => 'modules',
            'action' => $action,
            'cartes' => array_map(fn (string $id): array => $this->carte($requete, $id), $ids),
            'avec' => array_map(fn (string $id): array => $this->carte($requete, $id), $avec),
            'ecartes' => array_map(fn (string $id): array => $this->carte($requete, $id), $ecartes),
            'consequences' => $consequences,
            'migrations' => $migrations,
        ], $requete);
    }

    public function appliquerLot(Request $requete): Response
    {
        [$action, $ids] = $this->lot($requete, (array) ($requete->post('ids') ?? []), $requete->post('action'));
        if ([] === $ids) {
            return $this->rediriger($requete, self::PAGE, 'core.modules.lot.erreurs.vide', 'erreur');
        }
        $actifs = $this->kernel->modules()->idsActifs();
        try {
            if ('activer' === $action) {
                $avec = [];
                foreach ($ids as $id) {
                    $avec = [...$avec, ...$this->presentation->dependancesAActiver($id)];
                }
                $nouveaux = $this->gestionModules->definirActifs(array_values(array_unique([...$actifs, ...$ids, ...$avec])), $this->utilisateur($requete));
                if ($this->gestionModules->ontDesMigrations($nouveaux)) {
                    return $this->rediriger($requete, '/mise-a-jour', 'core.modules.messages.mise_a_jour');
                }

                return $this->rediriger($requete, self::PAGE, 'core.modules.messages.active', 'succes', ['nombre' => \count($nouveaux)]);
            }
            $retires = [];
            foreach ($ids as $id) {
                $retires = [...$retires, $id, ...$this->presentation->dependantsActifs($id)];
            }
            $retires = array_values(array_unique($retires));
            $this->gestionModules->definirActifs(array_values(array_diff($actifs, $retires)), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::PAGE, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, self::PAGE, 'core.modules.messages.desactive', 'succes', ['nombre' => \count($retires)]);
    }

    /** Onglet Auteurs de confiance (§4.1). */
    public function auteurs(Request $requete): Response
    {
        return $this->vues->reponse('admin/parametres/modules_auteurs.html.twig', [
            'page' => 'modules',
            'auteurs' => $this->auteurs->lister(),
            'saisie' => ['nom' => '', 'cle' => ''],
            'erreur' => null,
        ], $requete);
    }

    public function ajouterAuteur(Request $requete): Response
    {
        $nom = \is_string($requete->post('nom')) ? $requete->post('nom') : '';
        $cle = \is_string($requete->post('cle_publique')) ? $requete->post('cle_publique') : '';
        try {
            $this->auteurs->ajouter($nom, $cle, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->vues->reponse('admin/parametres/modules_auteurs.html.twig', [
                'page' => 'modules',
                'auteurs' => $this->auteurs->lister(),
                'saisie' => ['nom' => $nom, 'cle' => $cle],
                'erreur' => $e->cleMessage,
            ], $requete, 422);
        }

        return $this->rediriger($requete, '/admin/parametres/modules/auteurs', 'core.modules.auteurs.ajoute');
    }

    public function retirerAuteur(Request $requete, string $id): Response
    {
        try {
            $this->auteurs->retirer((int) $id, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/parametres/modules/auteurs', $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/admin/parametres/modules/auteurs', 'core.modules.auteurs.retire');
    }

    /**
     * Lot demandé : action valide et modules connus ; les modules tiers non acceptés sont écartés.
     *
     * @param array<mixed> $brut
     *
     * @return array{0: string, 1: list<string>, 2: list<string>}
     */
    private function lot(Request $requete, array $brut, mixed $action): array
    {
        $action = 'desactiver' === $action ? 'desactiver' : 'activer';
        $cartes = [];
        foreach ($this->presentation->cartes($this->utilisateur($requete)) as $carte) {
            $cartes[$carte['id']] = $carte;
        }
        $ids = [];
        $ecartes = [];
        foreach (array_unique(array_filter($brut, 'is_string')) as $id) {
            $carte = $cartes[$id] ?? null;
            if (null === $carte) {
                continue;
            }
            if ($carte['a_accepter']) {
                $ecartes[] = $id;
            } elseif ('activer' === $action && !$carte['actif'] && $carte['disponible']) {
                $ids[] = $id;
            } elseif ('desactiver' === $action && $carte['actif'] && $carte['desactivable']) {
                $ids[] = $id;
            }
        }
        sort($ids);

        return [$action, $ids, $ecartes];
    }

    /** @return array<string, mixed> */
    private function carte(Request $requete, string $id): array
    {
        return $this->presentation->carteDe($id, $this->utilisateur($requete)) ?? throw HttpException::introuvable();
    }
}
