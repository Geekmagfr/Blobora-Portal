<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Aide\FournisseurAideInterface;
use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\EtatModulesDepot;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Module\ManifesteInvalide;
use PortailAsso\Core\Kernel\Module\ModuleInterface;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;

/**
 * Ce que montre la page Paramètres → Modules (docs/specifications/modules.md §5 à §7) :
 * une carte par module, construite uniquement à partir de ses déclarations (manifeste,
 * Module.php, table `modules`), et les conséquences d'une activation ou d'une désactivation.
 * Rien n'est saisi deux fois.
 */
final class PresentationModules
{
    public function __construct(
        private readonly Kernel $kernel,
        private readonly Navigation $navigation,
        private readonly FournisseurAideInterface $aide,
        private readonly EtatModulesDepot $etats,
    ) {
    }

    /**
     * Cartes de tous les modules : actifs d'abord, puis inactifs, puis indisponibles.
     *
     * @return list<array<string, mixed>>
     */
    public function cartes(Utilisateur $utilisateur): array
    {
        $registre = $this->registre();
        $refuses = $this->kernel->modulesRefuses();
        $espaces = [];
        foreach ($this->navigation->construire($utilisateur, '/admin/parametres/modules')['espaces'] as $espace) {
            $espaces[(string) $espace['id']] = (string) $espace['url'];
        }
        $centreAide = null !== $this->aide->centre($utilisateur);

        $cartes = [];
        foreach ($registre->disponibles() as $id => $module) {
            $cartes[] = $this->carte($module, $registre, $refuses[$id] ?? null, $espaces[$id] ?? null, $centreAide);
        }
        foreach ($registre->indisponibles() as $id => $erreurs) {
            $cartes[] = [
                'id' => $id, 'nom' => $id, 'description' => null, 'version' => null, 'auteur' => null, 'officiel' => true,
                'actif' => false, 'disponible' => false, 'raison' => implode(' ; ', $erreurs), 'acces' => [], 'ouvrir' => null,
                'configurer' => null, 'documentation' => null, 'desactivable' => false, 'dependances' => [], 'dependants' => [], 'etat' => null,
            ];
        }
        $rang = static fn (array $c): int => $c['actif'] ? 0 : ($c['disponible'] ? 1 : 2);
        usort($cartes, static fn (array $a, array $b): int => [$rang($a), $a['id']] <=> [$rang($b), $b['id']]);

        return $cartes;
    }

    /** @return array<string, mixed>|null */
    public function carteDe(string $id, Utilisateur $utilisateur): ?array
    {
        foreach ($this->cartes($utilisateur) as $carte) {
            if ($carte['id'] === $id) {
                return $carte;
            }
        }

        return null;
    }

    /**
     * Modules actifs qui dépendent de celui-ci, directement ou non : ils seront désactivés avec lui.
     *
     * @return list<string>
     */
    public function dependantsActifs(string $id): array
    {
        $registre = $this->registre();
        $trouves = [];
        $aTraiter = [$id];
        while ([] !== $aTraiter) {
            $courant = array_shift($aTraiter);
            foreach ($registre->actifs() as $module) {
                if (!\in_array($module->id(), $trouves, true) && $module->id() !== $id && \array_key_exists($courant, $module->dependances())) {
                    $trouves[] = $module->id();
                    $aTraiter[] = $module->id();
                }
            }
        }
        sort($trouves);

        return $trouves;
    }

    /**
     * Modules inactifs à activer avec celui-ci (ses dépendances, directes ou non).
     *
     * @return list<string>
     *
     * @throws OperationRefusee dépendance absente
     */
    public function dependancesAActiver(string $id): array
    {
        $registre = $this->registre();
        $disponibles = $registre->disponibles();
        $trouves = [];
        $aTraiter = [$id];
        while ([] !== $aTraiter) {
            $courant = array_shift($aTraiter);
            foreach (array_keys($disponibles[$courant]->dependances()) as $dependance) {
                if ('core' === $dependance || \in_array($dependance, $trouves, true) || $registre->estActif($dependance)) {
                    continue;
                }
                if (!isset($disponibles[$dependance])) {
                    throw new OperationRefusee('core.modules.erreurs.dependance_absente');
                }
                $trouves[] = $dependance;
                $aTraiter[] = $dependance;
            }
        }
        sort($trouves);

        return $trouves;
    }

    /**
     * Ce qui disparaît si l'on désactive ce module et ceux qui en dépendent (§7.2) : à montrer
     * avant de confirmer. Calculé à partir des déclarations des modules actifs.
     *
     * @return array{modules: list<string>, dependants: list<string>, espaces: list<string>, actions: list<string>, taches: list<string>, publications: list<string>, evenements: list<string>, accueil: bool}
     */
    public function consequencesDesactivation(string $id): array
    {
        $registre = $this->registre();
        $conteneur = $this->kernel->conteneur();
        $dependants = $this->dependantsActifs($id);
        $resultat = ['modules' => [$id, ...$dependants], 'dependants' => $dependants, 'espaces' => [], 'actions' => [], 'taches' => [], 'publications' => [], 'evenements' => [], 'accueil' => false];
        foreach ($resultat['modules'] as $courant) {
            if (!$registre->estActif($courant)) {
                continue;
            }
            $module = $registre->module($courant);
            $espace = $module->espace();
            if (null !== $espace) {
                $resultat['espaces'][] = $espace['libelle'];
            }
            foreach ($module->actionsRapides() as $action) {
                $resultat['actions'][] = $action['libelle'];
            }
            foreach ($module->taches($conteneur) as $tache) {
                $resultat['taches'][] = $tache->libelle();
            }
            foreach ($module->publications($conteneur) as $publication) {
                $resultat['publications'][] = $publication->libelle();
            }
            foreach ($module->evenements() as $evenement) {
                if (!($evenement['interne'] ?? false)) {
                    $resultat['evenements'][] = $evenement['libelle'];
                }
            }
            $resultat['accueil'] = $resultat['accueil'] || [] !== $module->tuiles($conteneur) || [] !== $module->aFaire($conteneur);
        }

        return $resultat;
    }

    /** @return array<string, mixed> */
    private function carte(ModuleInterface $module, ModuleRegistry $registre, ?string $refus, ?string $urlEspace, bool $centreAide): array
    {
        $id = $module->id();
        try {
            $manifeste = $module->manifeste();
        } catch (ManifesteInvalide $e) {
            $manifeste = null;
            $refus ??= implode(' ; ', $e->erreurs);
        }
        $actif = $registre->estActif($id);
        $routes = $this->kernel->routes();

        // Configurer : route « <id>.reglages », sinon la première page de réglages déclarée en administration.
        $configurer = null;
        if ($actif) {
            if ($routes->aNom($id.'.reglages')) {
                $configurer = $routes->url($id.'.reglages');
            } else {
                foreach ($module->menu() as $entree) {
                    if ('administration' === ($entree['section'] ?? null) && $routes->aNom($entree['route'])) {
                        $configurer = $routes->url($entree['route']);
                        break;
                    }
                }
            }
        }

        // Documentation : l'aide embarquée (présentation seule pour un module inactif, §5.6), sinon le lien du manifeste.
        $composantAide = $manifeste?->composantAide() ?? $id;
        $documentation = null;
        if ($centreAide && null !== $module->dossierAide()) {
            $documentation = '/aide/'.$composantAide.($actif ? '' : '?depuis=modules');
        } elseif (isset($manifeste?->liens['documentation'])) {
            $documentation = $manifeste->liens['documentation'];
        }

        $dependances = [];
        foreach ($module->dependances() as $dependance => $contrainte) {
            if ('core' === $dependance) {
                continue;
            }
            $present = $registre->disponibles()[$dependance] ?? null;
            $dependances[] = [
                'id' => $dependance,
                'nom' => null === $present ? $dependance : $present->libelle(),
                'contrainte' => $contrainte,
                'present' => null !== $present,
                'actif' => $registre->estActif($dependance),
                'ok' => null !== $present && ModuleRegistry::satisfait($present->version(), $contrainte),
            ];
        }

        return [
            'id' => $id,
            'nom' => $module->libelle(),
            'description' => $manifeste?->description,
            'version' => $module->version(),
            'auteur' => $manifeste?->auteur,
            'officiel' => true,
            'actif' => $actif,
            'disponible' => null === $refus || $actif,
            'raison' => $actif ? null : $refus,
            'acces' => $this->acces($module, $actif),
            'ouvrir' => $actif ? $urlEspace : null,
            'configurer' => $configurer,
            'documentation' => $documentation,
            'desactivable' => $manifeste->desactivable ?? true,
            'dependances' => $dependances,
            'dependants' => $actif ? array_map(static fn (string $d): array => ['id' => $d, 'nom' => $registre->module($d)->libelle()], $this->dependantsActifs($id)) : [],
            'etat' => $this->etats->etat($id),
        ];
    }

    /**
     * Ligne « Accès », calculée et jamais déclarée (§5.4).
     *
     * @return list<array{code: string, libelle: string}>
     */
    private function acces(ModuleInterface $module, bool $actif): array
    {
        $acces = [];
        $espace = $module->espace();
        $minimum = null;
        foreach ($module->matrice() as $role => $permissions) {
            $r = Role::tryFrom($role);
            if (null !== $r && [] !== $permissions && (null === $minimum || $minimum->inclut($r))) {
                $minimum = $r;
            }
        }
        if (null === $espace && (null === $minimum || Role::Admin === $minimum)) {
            $acces[] = ['code' => 'administration', 'libelle' => 'core.modules.acces.administration'];
        } elseif (null !== $minimum) {
            $acces[] = ['code' => 'role', 'libelle' => 'core.modules.acces.'.$minimum->value];
        }
        // Les publications d'un module inactif ne sont pas interrogées : ses services ne sont pas chargés.
        if ($actif && [] !== $module->publications($this->kernel->conteneur())) {
            $acces[] = ['code' => 'public', 'libelle' => 'core.modules.acces.public'];
        }
        if (null !== $espace && ($espace['externe'] ?? false)) {
            $acces[] = ['code' => 'externe', 'libelle' => 'core.modules.acces.externe'];
        }

        return $acces;
    }

    private function registre(): ModuleRegistry
    {
        return $this->kernel->modules();
    }
}
