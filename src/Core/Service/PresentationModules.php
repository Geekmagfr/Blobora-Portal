<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Aide\FournisseurAideInterface;
use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Domain\Environnement\ModeEffet;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\CatalogueDepot;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\EtatModulesDepot;
use Blobora\Core\Infrastructure\Persistence\Migrateur;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\LecteurVersions;
use Blobora\Core\Kernel\Module\Manifeste;
use Blobora\Core\Kernel\Module\ManifesteInvalide;
use Blobora\Core\Kernel\Module\ModuleInterface;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Psr\Log\NullLogger;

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
        private readonly ConfianceModules $confiance,
        private readonly CatalogueDepot $catalogue,
        private readonly GardeEnvironnement $garde,
    ) {
    }

    /**
     * Effets déclarés par le module et ce qu'ils deviennent dans l'environnement courant (ADR 0043).
     *
     * @param list<string> $effets
     *
     * @return list<array{effet: Effet, mode: ModeEffet}>
     */
    private function effets(array $effets): array
    {
        $liste = [];
        foreach ($effets as $code) {
            $effet = Effet::tryFrom($code);
            if (null !== $effet) {
                $liste[] = ['effet' => $effet, 'mode' => $this->garde->mode($effet)];
            }
        }

        return $liste;
    }

    /** @var array<string, array{composant: string, source: string, version: string, noyau: ?string, date_version: ?string, nouveautes: string, verifie_le: string}>|null */
    private ?array $versionsAnnoncees = null;

    /**
     * Versions annoncées par les catalogues lus (phase 47), mémorisées pour la requête.
     *
     * @return array<string, array{composant: string, source: string, version: string, noyau: ?string, date_version: ?string, nouveautes: string, archive: ?string, sha256: ?string, taille: ?int, php: ?string, officiel: bool, nom: ?string, description: ?string, dependances: array<string, string>, verifie_le: string}>
     */
    public function versionsAnnoncees(): array
    {
        return $this->versionsAnnoncees ??= $this->catalogue->versions();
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
        foreach ($registre->tiersNonCharges() as $id => $tiers) {
            $cartes[] = $this->carteTiersNonCharge($id, $tiers);
        }
        foreach ($registre->indisponibles() as $id => $erreurs) {
            $cartes[] = self::carteVide($id) + ['raison' => implode(' ; ', $erreurs)];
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
     * Panneau Détails (docs/specifications/modules.md §6) : tout est lu dans les déclarations
     * existantes. Pour un module tiers non accepté, seul son manifeste est lu.
     *
     * @return array<string, mixed>|null
     */
    public function details(string $id, Utilisateur $utilisateur): ?array
    {
        $carte = $this->carteDe($id, $utilisateur);
        if (null === $carte) {
            return null;
        }
        $registre = $this->registre();
        $manifeste = null;
        if (isset($registre->disponibles()[$id])) {
            try {
                $manifeste = $registre->module($id)->manifeste();
            } catch (ManifesteInvalide) {
            }
        } elseif (isset($registre->tiersNonCharges()[$id])) {
            $manifeste = $registre->tiersNonCharges()[$id]['manifeste'];
        }
        $notes = [];
        $notesErreur = false;
        if (null !== $manifeste?->dossier) {
            try {
                $notes = LecteurVersions::dansDossier($manifeste->dossier);
            } catch (ManifesteInvalide) {
                $notesErreur = true;
            }
        }
        $details = $carte + [
            'notes_version' => $notes,
            'notes_erreur' => $notesErreur,
            'description_longue' => $manifeste?->descriptionLongue,
            'ajoute' => null,
            'droits' => null,
            'donnees' => null,
            'prefixe' => $id.'_',
        ];
        if (!$carte['charge']) {
            return $details;
        }

        $module = $registre->module($id);
        $conteneur = $this->kernel->conteneur();
        $actif = $carte['actif'];

        // Ce que le module ajoute : déclarations statiques toujours, services seulement s'il est actif.
        $ajoute = [
            'espace' => $module->espace()['libelle'] ?? null,
            'menus' => array_values(array_map(static fn (array $e): string => $e['libelle'], $module->menu())),
            'actions' => array_values(array_map(static fn (array $a): string => $a['libelle'], $module->actionsRapides())),
            'evenements' => array_values(array_map(static fn (array $e): string => $e['libelle'], $module->evenements())),
            'taches' => [], 'publications' => [], 'commandes' => [], 'accueil' => null, 'corbeilles' => [], 'champs' => [], 'demo' => false,
        ];
        if ($actif) {
            foreach ($module->taches($conteneur) as $tache) {
                $ajoute['taches'][] = ['libelle' => $tache->libelle(), 'derniere' => $this->derniereExecution($tache->nom())];
            }
            $ajoute['publications'] = array_map(static fn ($p): string => $p->libelle(), $module->publications($conteneur));
            $ajoute['commandes'] = array_map(static fn ($c): string => $c->nom(), $module->commandes($conteneur));
            $ajoute['accueil'] = ['tuiles' => \count($module->tuiles($conteneur)), 'a_faire' => \count($module->aFaire($conteneur))];
            $ajoute['corbeilles'] = array_map(static fn ($c): string => $c->libelle(), $module->corbeilles($conteneur));
            $ajoute['champs'] = array_map(static fn ($c): string => $c->libelle(), $module->ciblesChamps($conteneur));
            $ajoute['demo'] = [] !== $module->jeuxDemo($conteneur);
        }
        $details['ajoute'] = $ajoute;

        // Droits : permissions déclarées, en tableau par rôle.
        $matrice = $module->matrice();
        $lignes = [];
        foreach ($module->permissions() as $code => $libelle) {
            $roles = [];
            foreach (Role::cases() as $role) {
                $roles[$role->value] = \in_array($code, $matrice[$role->value] ?? [], true);
            }
            $lignes[] = ['code' => $code, 'libelle' => $libelle, 'roles' => $roles];
        }
        $details['droits'] = ['roles' => array_map(static fn (Role $r): string => $r->value, Role::cases()), 'lignes' => $lignes];

        // Données : migrations appliquées et en attente.
        $dossier = $module->dossierMigrations();
        $appliquees = 0;
        $enAttente = 0;
        if (null !== $dossier) {
            $migrateur = new Migrateur($this->kernel->conteneur()->get(Connexion::class), [$id => $dossier], new NullLogger());
            $appliquees = \count($migrateur->appliquees()[$id] ?? []);
            $enAttente = \count($migrateur->enAttente());
        }
        $details['donnees'] = ['migrations' => null !== $dossier, 'appliquees' => $appliquees, 'en_attente' => $enAttente];

        return $details;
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

    /** @return array{le: string, resultat: string}|null */
    private function derniereExecution(string $nom): ?array
    {
        $connexion = $this->kernel->conteneur()->get(Connexion::class);
        if (!$connexion->tableExiste('taches_executions')) {
            return null;
        }
        $requete = $connexion->pdo()->prepare('SELECT debut_le, resultat FROM taches_executions WHERE nom = :nom ORDER BY debut_le DESC LIMIT 1');
        $requete->execute(['nom' => $nom]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? ['le' => (string) $ligne['debut_le'], 'resultat' => (string) $ligne['resultat']] : null;
    }

    /**
     * Environnements où le module fonctionne (ADR 0045), en clés de traduction ; null : tous.
     *
     * @return list<string>|null
     */
    private static function environnements(?Manifeste $manifeste): ?array
    {
        if (null === $manifeste?->environnements) {
            return null;
        }

        return array_map(static fn (EnvironnementPortail $e): string => $e->libelle(), $manifeste->environnements);
    }

    /** @return array<string, mixed> */
    private static function carteVide(string $id): array
    {
        return [
            'id' => $id, 'nom' => $id, 'description' => null, 'version' => null, 'auteur' => null, 'licence' => null, 'liens' => [],
            'officiel' => false, 'confiance' => null, 'actif' => false, 'disponible' => false, 'charge' => false, 'a_accepter' => false,
            'version_acceptee' => null, 'raison' => null, 'acces' => [], 'ouvrir' => null, 'configurer' => null, 'documentation' => null,
            'desactivable' => false, 'dependances' => [], 'dependants' => [], 'etat' => null, 'mise_a_jour' => null, 'services_externes' => [], 'effets' => [],
            'environnements' => null, 'hors_environnement' => false, 'retiree' => null,
        ];
    }

    /**
     * Carte d'un module tiers connu par son seul manifeste : aucun code du module n'est exécuté.
     *
     * @param array{manifeste: Manifeste, raison: ?string, version_acceptee?: string} $tiers
     *
     * @return array<string, mixed>
     */
    private function carteTiersNonCharge(string $id, array $tiers): array
    {
        $m = $tiers['manifeste'];
        $estCle = static fn (string $texte): bool => 1 === preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/', $texte);
        $dependances = [];
        $registre = $this->registre();
        foreach ($m->dependances as $dependance => $contrainte) {
            $present = $registre->disponibles()[$dependance] ?? null;
            $dependances[] = ['id' => $dependance, 'nom' => null === $present ? $dependance : $present->libelle(), 'contrainte' => $contrainte,
                'present' => null !== $present, 'actif' => $registre->estActif($dependance), 'ok' => null !== $present && ModuleRegistry::satisfait($present->version(), $contrainte)];
        }

        return [
            // Les traductions d'un module non accepté ne sont pas chargées (ce sont des fichiers PHP) : texte du manifeste, ou identifiant.
            'nom' => $estCle($m->nom) ? ucfirst($id) : $m->nom,
            'description' => $estCle($m->description) ? null : $m->description,
            'version' => $m->version,
            'auteur' => $m->auteur,
            'licence' => $m->licence,
            'liens' => $m->liens,
            'confiance' => $this->confiance->evaluer($m, true),
            'disponible' => null === $tiers['raison'],
            'a_accepter' => null === $tiers['raison'],
            'version_acceptee' => $tiers['version_acceptee'] ?? null,
            'raison' => $tiers['raison'],
            'documentation' => $m->liens['documentation'] ?? null,
            'dependances' => $dependances,
            'etat' => $this->etats->etat($id), 'mise_a_jour' => null,
            'services_externes' => $m->servicesExternes,
            'effets' => $this->effets($m->effets),
            'environnements' => self::environnements($m),
            'hors_environnement' => null !== $registre->raisonEnvironnement($m),
            'texte_libre' => true,
        ] + self::carteVide($id);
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
        // Réservé à d'autres environnements (ADR 0045) : Indisponible, même s'il n'est pas demandé actif.
        $refus ??= $registre->raisonEnvironnement($manifeste);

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

        $tiers = $registre->estTiers($id);

        return [
            'id' => $id,
            'nom' => $module->libelle(),
            'description' => $manifeste?->description,
            'version' => $module->version(),
            'auteur' => $manifeste?->auteur,
            'licence' => $manifeste?->licence,
            'liens' => $manifeste->liens ?? [],
            'officiel' => !$tiers,
            'confiance' => $this->confiance->evaluer($manifeste, $tiers),
            'charge' => true,
            'a_accepter' => false,
            'version_acceptee' => null,
            'services_externes' => $manifeste->servicesExternes ?? [],
            'effets' => $this->effets($manifeste->effets ?? []),
            'environnements' => self::environnements($manifeste),
            'hors_environnement' => null !== $registre->raisonEnvironnement($manifeste),
            'texte_libre' => false,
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
            'mise_a_jour' => VerificationVersions::miseAJour($this->versionsAnnoncees(), $id, $module->version()),
            'retiree' => VerificationVersions::retirees($this->versionsAnnoncees(), [$id => $module->version()])[$id] ?? null,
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
