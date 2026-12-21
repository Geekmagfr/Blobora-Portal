<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel\Module;

use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\RouteCollection;

/**
 * Découvre les modules (src/Modules/<Nom>/Module.php), détermine lesquels sont
 * actifs et agrège leurs déclarations pour le noyau.
 */
final class ModuleRegistry
{
    /** @var array<string, ModuleInterface> id => module, tous les modules découverts */
    private array $disponibles = [];

    /** @var list<string> */
    private array $actifs = [];

    /** @var array<string, list<string>> dossier en minuscules => erreurs : modules écartés à la découverte (manifeste invalide) */
    private array $indisponibles = [];

    /** @var array<string, Manifeste> modules tiers chargés (acceptés), par identifiant */
    private array $tiers = [];

    /** @var array<string, array{manifeste: Manifeste, raison: ?string, version_acceptee?: string}> modules tiers connus par leur manifeste mais non chargés */
    private array $tiersNonCharges = [];

    /** Environnement du portail : un module réservé à d'autres environnements n'est jamais activé (ADR 0045). */
    private ?EnvironnementPortail $environnement = null;

    /** @var array<string, string> modules demandés mais refusés à cause de l'environnement : id => raison */
    private array $horsEnvironnement = [];

    /** Libellés des raisons (le registre n'a pas de traducteur ; les autres raisons sont aussi en français). */
    private const LIBELLES_ENVIRONNEMENTS = [
        'production' => 'Production', 'preproduction' => 'Pré-production', 'recette' => 'Recette',
        'qualification' => 'Qualification', 'developpement' => 'Développement',
    ];

    /** @param iterable<ModuleInterface> $modules */
    public function __construct(iterable $modules = [])
    {
        foreach ($modules as $module) {
            $this->enregistrer($module);
        }
    }

    /**
     * Découverte sur le disque : chaque sous-dossier de src/Modules contenant
     * Module.php fournit la classe Blobora\Modules\<Nom>\Module.
     */
    public static function decouvrir(string $dossierModules): self
    {
        $registre = new self();
        if (!is_dir($dossierModules)) {
            return $registre;
        }
        self::enregistrerChargeur($dossierModules);
        $dossiers = glob(rtrim($dossierModules, '/').'/*/Module.php') ?: [];
        sort($dossiers);
        foreach ($dossiers as $fichier) {
            $nom = basename(\dirname($fichier));
            $classe = 'Blobora\\Modules\\'.$nom.'\\Module';
            if (!class_exists($classe)) {
                require_once $fichier;
            }
            if (!class_exists($classe) || !is_subclass_of($classe, ModuleInterface::class)) {
                throw new \RuntimeException(sprintf('Le fichier "%s" doit définir la classe %s implémentant ModuleInterface.', $fichier, $classe));
            }
            try {
                $registre->enregistrer(new $classe());
            } catch (ManifesteInvalide $e) {
                // Un manifeste invalide rend le module indisponible, jamais le portail (spécification §3.2).
                $registre->indisponibles[strtolower($nom)] = $e->erreurs;
            }
        }

        return $registre;
    }

    /**
     * Chargeur PSR-4 des modules officiels (ADR 0041) : Blobora\Modules\<Nom>\… → src/Modules/<Nom>/….
     * L'archive de distribution ne met pas les modules dans la classmap de Composer : un module
     * installé ou remplacé à part est ainsi toujours chargé depuis son dossier. En développement,
     * autoload-dev de Composer fait de même (tests, PHPStan).
     */
    public static function enregistrerChargeur(string $dossierModules): void
    {
        static $enregistres = [];
        $source = realpath($dossierModules);
        if (false === $source || isset($enregistres[$source])) {
            return;
        }
        $enregistres[$source] = true;
        $prefixe = 'Blobora\\Modules\\';
        spl_autoload_register(static function (string $classe) use ($prefixe, $source): void {
            if (!str_starts_with($classe, $prefixe)) {
                return;
            }
            $relatif = str_replace('\\', '/', substr($classe, \strlen($prefixe)));
            if (1 !== preg_match('#^[A-Za-z0-9_/]+$#', $relatif) || str_contains($relatif, '..')) {
                return;
            }
            $fichier = realpath($source.'/'.$relatif.'.php');
            // Jamais en dehors de src/Modules/.
            if (false !== $fichier && str_starts_with($fichier, $source.\DIRECTORY_SEPARATOR)) {
                require_once $fichier;
            }
        });
    }

    /**
     * Fixe l'environnement du portail, avant l'ajout des extensions et l'activation (ADR 0045).
     * Sans appel (tests unitaires, installateur), aucun module n'est écarté pour son environnement.
     */
    public function definirEnvironnement(EnvironnementPortail $environnement): void
    {
        $this->environnement = $environnement;
    }

    public function environnement(): ?EnvironnementPortail
    {
        return $this->environnement;
    }

    /**
     * Raison pour laquelle ce manifeste ne peut pas fonctionner dans l'environnement du portail,
     * ou null s'il le peut (champ `environnements` absent ou environnement prévu).
     */
    public function raisonEnvironnement(?Manifeste $manifeste): ?string
    {
        if (null === $manifeste || null === $this->environnement || $manifeste->fonctionneEn($this->environnement)) {
            return null;
        }

        return self::raisonReserve((array) $manifeste->environnements, $this->environnement);
    }

    /** @param list<EnvironnementPortail> $autorises */
    public static function raisonReserve(array $autorises, EnvironnementPortail $environnement): string
    {
        return sprintf(
            'réservé aux environnements %s ; ce portail est en %s',
            implode(', ', array_map(static fn (EnvironnementPortail $e): string => self::LIBELLES_ENVIRONNEMENTS[$e->value], $autorises)),
            self::LIBELLES_ENVIRONNEMENTS[$environnement->value],
        );
    }

    /** Manifeste d'un module découvert (null s'il n'en a pas ou s'il est invalide). */
    public function manifesteDe(string $id): ?Manifeste
    {
        $module = $this->disponibles[$id] ?? null;
        if ($module instanceof ModuleAbstrait) {
            try {
                return $module->manifeste();
            } catch (ManifesteInvalide) {
                return null;
            }
        }

        return isset($this->tiersNonCharges[$id]) ? $this->tiersNonCharges[$id]['manifeste'] : null;
    }

    /**
     * Modules demandés actifs (base ou configuration) mais non chargés à cause de l'environnement :
     * ils restent marqués actifs et reviennent seuls dans un environnement prévu (Maintenance les signale).
     *
     * @return array<string, string> id => raison
     */
    public function horsEnvironnement(): array
    {
        return $this->horsEnvironnement;
    }

    public function enregistrer(ModuleInterface $module): void
    {
        $id = $module->id();
        if (1 !== preg_match('/^[a-z][a-z0-9_]{1,29}$/', $id)) {
            throw new \InvalidArgumentException(sprintf('Identifiant de module invalide : "%s" (minuscules, chiffres, _ ; 2 à 30 caractères).', $id));
        }
        if (isset($this->disponibles[$id])) {
            throw new \LogicException(sprintf('Le module "%s" est déclaré deux fois.', $id));
        }
        $this->disponibles[$id] = $module;
    }

    /**
     * Active les modules listés, dans un ordre respectant leurs dépendances.
     * Un module dont une dépendance manque n'est pas activé et est signalé.
     *
     * @param list<string> $ids
     *
     * @return array<string, string> modules refusés : id => raison
     */
    public function activer(array $ids, string $versionNoyau): array
    {
        $refuses = [];
        $this->actifs = [];
        $this->horsEnvironnement = [];
        $candidats = array_values(array_unique(array_filter($ids, fn (string $id): bool => isset($this->disponibles[$id]))));
        foreach ($ids as $id) {
            if (!isset($this->disponibles[$id])) {
                $refuses[$id] = isset($this->tiersNonCharges[$id]) && null !== ($raison = $this->raisonEnvironnement($this->tiersNonCharges[$id]['manifeste']))
                    ? ($this->horsEnvironnement[$id] = $raison)
                    : 'module introuvable';
            }
        }
        // Un module réservé à d'autres environnements n'est jamais activé : rien de lui n'est enregistré (ADR 0045).
        foreach ($candidats as $index => $id) {
            $raison = $this->raisonEnvironnement($this->manifesteDe($id));
            if (null !== $raison) {
                $refuses[$id] = $this->horsEnvironnement[$id] = $raison;
                unset($candidats[$index]);
            }
        }
        $candidats = array_values($candidats);

        // Résolution simple des dépendances par passes successives.
        $progression = true;
        while ($progression && [] !== $candidats) {
            $progression = false;
            foreach ($candidats as $index => $id) {
                $raison = $this->dependanceManquante($this->disponibles[$id], $versionNoyau, $candidats);
                if (null !== $raison) {
                    continue;
                }
                $this->actifs[] = $id;
                unset($candidats[$index]);
                $progression = true;
            }
            $candidats = array_values($candidats);
        }
        foreach ($candidats as $id) {
            $refuses[$id] = (string) $this->dependanceManquante($this->disponibles[$id], $versionNoyau, []);
        }

        return $refuses;
    }

    /** @param list<string> $enAttente */
    private function dependanceManquante(ModuleInterface $module, string $versionNoyau, array $enAttente): ?string
    {
        foreach ($module->dependances() as $dependance => $contrainte) {
            if ('core' === $dependance) {
                if (!self::satisfait($versionNoyau, $contrainte)) {
                    return sprintf('nécessite le noyau %s (version actuelle %s)', $contrainte, $versionNoyau);
                }
                continue;
            }
            if (in_array($dependance, $this->actifs, true)) {
                if (!self::satisfait($this->disponibles[$dependance]->version(), $contrainte)) {
                    return sprintf('nécessite le module %s %s', $dependance, $contrainte);
                }
                continue;
            }
            if (in_array($dependance, $enAttente, true)) {
                return sprintf('attend le module %s', $dependance);
            }
            if (isset($this->horsEnvironnement[$dependance])) {
                return sprintf('dépend du module %s, %s', $dependance, $this->horsEnvironnement[$dependance]);
            }
            $manifeste = $this->manifesteDe($dependance);
            if (null !== ($raison = $this->raisonEnvironnement($manifeste))) {
                return sprintf('dépend du module %s, %s', $dependance, $raison);
            }

            return sprintf('nécessite le module %s, non activé', $dependance);
        }

        return null;
    }

    /**
     * Contrainte de version : "*", ">=1.2", ou plusieurs bornes séparées par des
     * espaces, toutes requises (">=1.11 <2"). Opérateurs : >=, >, <=, <, =.
     */
    public static function satisfait(string $version, string $contrainte): bool
    {
        $contrainte = trim($contrainte);
        if ('' === $contrainte || '*' === $contrainte) {
            return true;
        }
        $bornes = preg_split('/\s+(?=[<>=])/', $contrainte) ?: [];
        foreach ($bornes as $borne) {
            if (1 !== preg_match('/^(>=|<=|>|<|=)\s*(\d+(?:\.\d+){0,2})$/', trim($borne), $m)) {
                throw new \InvalidArgumentException(sprintf('Contrainte de version non prise en charge : "%s".', $contrainte));
            }
            $operateur = '=' === $m[1] ? '==' : $m[1];
            if (!version_compare(self::normaliser($version), self::normaliser($m[2]), $operateur)) {
                return false;
            }
        }

        return true;
    }

    private static function normaliser(string $version): string
    {
        $version = rtrim((string) preg_replace('/[^0-9.].*$/', '', $version), '.');
        $parties = '' === $version ? [] : explode('.', $version);

        // « 2 » et « 2.0.0 » sont la même version : on complète à trois nombres.
        return implode('.', array_pad(\array_slice($parties, 0, 3), 3, '0'));
    }

    /**
     * Ajoute les modules de `extensions/` (ADR 0037) : seuls ceux que l'administrateur a acceptés
     * sont chargés ; les autres ne sont connus que par leur manifeste (aucun code exécuté).
     *
     * @param array<string, string> $acceptes id => version acceptée : une autre version n'est pas chargée
     */
    public function ajouterExtensions(Extensions $extensions, array $acceptes, bool $autorisees): void
    {
        foreach ($extensions->erreurs() as $dossier => $erreurs) {
            $this->indisponibles[$dossier] = $erreurs;
        }
        foreach ($extensions->manifestes() as $id => $manifeste) {
            if (isset($this->disponibles[$id])) {
                $this->indisponibles[$id] = ['identifiant déjà utilisé par un autre module'];
                continue;
            }
            if (!$autorisees) {
                $this->tiersNonCharges[$id] = ['manifeste' => $manifeste, 'raison' => 'modules d\'autres auteurs désactivés par la configuration (modules.tiers)'];
                continue;
            }
            // Réservé à d'autres environnements : jamais chargé, même accepté (ADR 0045).
            if (null !== ($raison = $this->raisonEnvironnement($manifeste))) {
                $this->tiersNonCharges[$id] = ['manifeste' => $manifeste, 'raison' => $raison] + (isset($acceptes[$id]) ? ['version_acceptee' => $acceptes[$id]] : []);
                continue;
            }
            if (!isset($acceptes[$id])) {
                $this->tiersNonCharges[$id] = ['manifeste' => $manifeste, 'raison' => null];
                continue;
            }
            if ($acceptes[$id] !== $manifeste->version) {
                // Code modifié depuis l'acceptation : rien n'est exécuté avant une nouvelle acceptation.
                $this->tiersNonCharges[$id] = ['manifeste' => $manifeste, 'raison' => null, 'version_acceptee' => $acceptes[$id]];
                continue;
            }
            try {
                $this->enregistrer($extensions->charger($id));
                $this->tiers[$id] = $manifeste;
            } catch (\Throwable $e) {
                $this->tiersNonCharges[$id] = ['manifeste' => $manifeste, 'raison' => $e->getMessage()];
            }
        }
    }

    public function estTiers(string $id): bool
    {
        return isset($this->tiers[$id]) || isset($this->tiersNonCharges[$id]);
    }

    /** @return array<string, array{manifeste: Manifeste, raison: ?string, version_acceptee?: string}> modules tiers non chargés (non acceptés, ou en erreur) */
    public function tiersNonCharges(): array
    {
        return $this->tiersNonCharges;
    }

    /**
     * Dossiers de traductions propres des modules chargés (modules tiers acceptés, actifs ou non :
     * leur nom s'affiche sur la page Modules).
     *
     * @return array<string, string> composant => dossier
     */
    public function dossiersTraductions(): array
    {
        $dossiers = [];
        foreach ($this->disponibles as $module) {
            $dossier = $module->dossierTraductions();
            if (null !== $dossier) {
                $dossiers[$module->id()] = $dossier;
            }
        }

        return $dossiers;
    }

    /** @return array<string, list<string>> modules écartés à la découverte : id présumé => erreurs du manifeste */
    public function indisponibles(): array
    {
        return $this->indisponibles;
    }

    /** @return array<string, ModuleInterface> */
    public function disponibles(): array
    {
        return $this->disponibles;
    }

    /** @return list<ModuleInterface> dans l'ordre d'activation */
    public function actifs(): array
    {
        return array_map(fn (string $id): ModuleInterface => $this->disponibles[$id], $this->actifs);
    }

    /** @return list<string> */
    public function idsActifs(): array
    {
        return $this->actifs;
    }

    public function estActif(string $id): bool
    {
        return in_array($id, $this->actifs, true);
    }

    public function module(string $id): ModuleInterface
    {
        return $this->disponibles[$id] ?? throw new \InvalidArgumentException(sprintf('Module "%s" inconnu.', $id));
    }

    public function enregistrerRoutes(RouteCollection $routes): void
    {
        foreach ($this->actifs() as $module) {
            $routes->groupe('', static fn (RouteCollection $r) => $module->routes($r), [], $module->id());
        }
    }

    public function enregistrerServices(Container $conteneur): void
    {
        foreach ($this->actifs() as $module) {
            $module->services($conteneur);
        }
    }

    /** @return array<string, string> */
    public function permissions(): array
    {
        $permissions = [];
        foreach ($this->actifs() as $module) {
            foreach ($module->permissions() as $code => $libelle) {
                if (!str_starts_with($code, $module->id().'.')) {
                    throw new \LogicException(sprintf('La permission "%s" du module %s doit être préfixée "%s.".', $code, $module->id(), $module->id()));
                }
                $permissions[$code] = $libelle;
            }
        }

        return $permissions;
    }

    /** @return array<string, list<string>> rôle => permissions, fusion de tous les modules actifs */
    public function matrice(): array
    {
        $matrice = [];
        foreach ($this->actifs() as $module) {
            foreach ($module->matrice() as $role => $permissions) {
                $matrice[$role] = array_values(array_unique([...($matrice[$role] ?? []), ...$permissions]));
            }
        }

        return $matrice;
    }

    /** @return list<array{libelle: string, route: string, icone?: string, permission?: string, ordre: int, section?: string, resume?: string, prefixe?: string, module: string}> */
    public function menu(): array
    {
        $entrees = [];
        foreach ($this->actifs() as $module) {
            foreach ($module->menu() as $entree) {
                $entrees[] = $entree + ['module' => $module->id(), 'ordre' => 100];
            }
        }
        usort($entrees, static fn (array $a, array $b): int => ($a['ordre'] ?? 100) <=> ($b['ordre'] ?? 100));

        return $entrees;
    }

    /**
     * Widgets du tableau de bord de l'espace d'un module actif, triés par ordre ;
     * l'identifiant doit porter le préfixe du module.
     *
     * @return list<WidgetInterface>
     */
    public function widgetsDe(string $id, Container $conteneur): array
    {
        if (!$this->estActif($id)) {
            return [];
        }
        $module = $this->module($id);

        return self::trierWidgets(self::prefixes($module, $module->widgets($conteneur), 'widget'));
    }

    /** @return list<WidgetInterface> tuiles de l'accueil, tous modules actifs, par ordre d'espace puis de tuile */
    public function tuiles(Container $conteneur): array
    {
        $tuiles = [];
        foreach ($this->espacesTries() as $module) {
            array_push($tuiles, ...self::trierWidgets(self::prefixes($module, $module->tuiles($conteneur), 'tuile')));
        }

        return $tuiles;
    }

    /** @return list<AFaireInterface> */
    public function aFaire(Container $conteneur): array
    {
        $sources = [];
        foreach ($this->espacesTries() as $module) {
            array_push($sources, ...self::prefixes($module, $module->aFaire($conteneur), 'source « À faire »'));
        }

        return $sources;
    }

    /** @return list<RechercheInterface> */
    public function recherches(Container $conteneur): array
    {
        $sources = [];
        foreach ($this->espacesTries() as $module) {
            array_push($sources, ...self::prefixes($module, $module->recherches($conteneur), 'source de recherche'));
        }

        return $sources;
    }

    /** @return list<array{libelle: string, route: string, icone?: string, permission?: string, ordre: int, module: string}> */
    public function actionsRapides(): array
    {
        $actions = [];
        foreach ($this->actifs() as $module) {
            foreach ($module->actionsRapides() as $action) {
                $actions[] = $action + ['module' => $module->id(), 'ordre' => 100];
            }
        }
        usort($actions, static fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);

        return $actions;
    }

    /**
     * Espaces déclarés par les modules actifs, par ordre.
     *
     * @return list<array{id: string, libelle: string, libelle_court: string, icone: string, ordre: int, route: ?string, externe: bool}>
     */
    public function espaces(): array
    {
        $espaces = [];
        foreach ($this->espacesTries() as $module) {
            $espace = $module->espace();
            if (null !== $espace) {
                $espaces[] = ['id' => $module->id(), 'libelle' => $espace['libelle'], 'libelle_court' => $espace['libelle_court'] ?? $espace['libelle'], 'icone' => $espace['icone'] ?? '', 'ordre' => $espace['ordre'] ?? 100,
                    'route' => $espace['route'] ?? null, 'externe' => $espace['externe'] ?? false, 'barre' => $espace['barre'] ?? $espace['ordre'] ?? 100];
            }
        }

        return $espaces;
    }

    /** @return list<ModuleInterface> modules actifs, ceux qui ont un espace d'abord, par ordre d'espace */
    private function espacesTries(): array
    {
        $modules = $this->actifs();
        usort($modules, static fn (ModuleInterface $a, ModuleInterface $b): int => ($a->espace()['ordre'] ?? 1000) <=> ($b->espace()['ordre'] ?? 1000));

        return $modules;
    }

    /**
     * @template T of WidgetInterface|AFaireInterface|RechercheInterface
     *
     * @param list<T> $elements
     *
     * @return list<T>
     */
    private static function prefixes(ModuleInterface $module, array $elements, string $nature): array
    {
        foreach ($elements as $element) {
            if (!str_starts_with($element->id(), $module->id().'.')) {
                throw new \LogicException(sprintf('L\'identifiant de %s "%s" du module %s doit être préfixé "%s.".', $nature, $element->id(), $module->id(), $module->id()));
            }
        }

        return $elements;
    }

    /**
     * @param list<WidgetInterface> $widgets
     *
     * @return list<WidgetInterface>
     */
    private static function trierWidgets(array $widgets): array
    {
        usort($widgets, static fn (WidgetInterface $a, WidgetInterface $b): int => $a->ordre() <=> $b->ordre());

        return $widgets;
    }

    /** @return list<\Blobora\Core\Taches\TacheInterface> */
    public function taches(Container $conteneur): array
    {
        $taches = [];
        foreach ($this->actifs() as $module) {
            foreach ($module->taches($conteneur) as $tache) {
                if (!str_starts_with($tache->nom(), $module->id().'.')) {
                    throw new \LogicException(sprintf('La tâche "%s" du module %s doit être préfixée "%s.".', $tache->nom(), $module->id(), $module->id()));
                }
                $taches[] = $tache;
            }
        }

        return $taches;
    }

    /** @return list<\Blobora\Core\Domain\Tiers\LiensTiersInterface> */
    public function liensTiers(Container $conteneur): array
    {
        $liens = [];
        foreach ($this->actifs() as $module) {
            array_push($liens, ...$module->liensTiers($conteneur));
        }

        return $liens;
    }

    /** @return list<\Blobora\Core\Domain\Enfant\LiensEnfantsInterface> déclarations des modules actifs (ADR 0056) */
    public function liensEnfants(Container $conteneur): array
    {
        $liens = [];
        foreach ($this->actifs() as $module) {
            array_push($liens, ...$module->liensEnfants($conteneur));
        }

        return $liens;
    }

    /** @return list<\Blobora\Core\Domain\Securite\AnonymisationCompteInterface> suites déclarées par les modules actifs */
    public function anonymisationComptes(Container $conteneur): array
    {
        $suites = [];
        foreach ($this->actifs() as $module) {
            array_push($suites, ...$module->anonymisationComptes($conteneur));
        }

        return $suites;
    }

    /** @return array<string, \Blobora\Core\Domain\Champ\CibleChampsInterface> cibles des modules actifs, par code */
    public function ciblesChamps(Container $conteneur): array
    {
        $cibles = [];
        foreach ($this->actifs() as $module) {
            foreach ($module->ciblesChamps($conteneur) as $cible) {
                $cibles[$cible->code()] = $cible;
            }
        }

        return $cibles;
    }

    /** @return array<string, \Blobora\Core\Domain\Corbeille\CorbeilleInterface> corbeilles des modules actifs, par type */
    public function corbeilles(Container $conteneur): array
    {
        $corbeilles = [];
        foreach ($this->actifs() as $module) {
            foreach ($module->corbeilles($conteneur) as $corbeille) {
                $corbeilles[$corbeille->type()] = $corbeille;
            }
        }

        return $corbeilles;
    }

    /** @return list<string> types d'entité dont les photos sont refusées par /media, modules inactifs compris */
    public function photosRestreintes(): array
    {
        $types = [];
        foreach ($this->disponibles as $module) {
            array_push($types, ...$module->photosRestreintes());
        }

        return array_values(array_unique($types));
    }

    /** @return list<\Blobora\Core\Domain\Maintenance\ControleInterface> contrôles de maintenance des modules actifs */
    public function controles(Container $conteneur): array
    {
        $controles = [];
        foreach ($this->actifs() as $module) {
            array_push($controles, ...$module->controles($conteneur));
        }

        return $controles;
    }

    /** @return list<\Blobora\Core\Domain\Demo\JeuDemoInterface> jeux de démonstration des modules actifs */
    public function jeuxDemo(Container $conteneur): array
    {
        $jeux = [];
        foreach ($this->actifs() as $module) {
            array_push($jeux, ...$module->jeuxDemo($conteneur));
        }
        // Les fournisseurs d'un contrat (référentiel des enfants) d'abord ; sinon l'ordre des modules.
        $prealables = array_filter($jeux, static fn (\Blobora\Core\Domain\Demo\JeuDemoInterface $j): bool => $j instanceof \Blobora\Core\Domain\Demo\JeuDemoPrealableInterface);

        return [...array_values($prealables), ...array_values(array_diff_key($jeux, $prealables))];
    }

    /** @return list<\Blobora\Core\Domain\Public\PublicationInterface> publications des modules actifs */
    public function publications(Container $conteneur): array
    {
        $publications = [];
        foreach ($this->actifs() as $module) {
            array_push($publications, ...$module->publications($conteneur));
        }

        return $publications;
    }

    /** @return array<string, array{libelle: string, message: string, interne?: bool}> événements déclarés par les modules actifs */
    public function evenements(): array
    {
        $evenements = [];
        foreach ($this->actifs() as $module) {
            $evenements += $module->evenements();
        }

        return $evenements;
    }

    /** @return array<string, array{libelle: string, message: string, interne?: bool}> événements proposés aux destinations de diffusion (Talk) */
    public function evenementsDiffusables(): array
    {
        return array_filter($this->evenements(), static fn (array $e): bool => !($e['interne'] ?? false));
    }

    /**
     * Profils d'application connectée des modules actifs (ADR 0049), par code ;
     * un profil mal déclaré (code non préfixé par son module, chemin ou portées
     * invalides) est ignoré.
     *
     * @return array<string, array{module: string, profil: \Blobora\Core\Domain\Identite\ProfilApplication}>
     */
    public function profilsApplications(): array
    {
        $profils = [];
        foreach ($this->actifs() as $module) {
            foreach ($module->profilsApplications() as $profil) {
                if ([] === $profil->erreurs($module->id()) && !isset($profils[$profil->code])) {
                    $profils[$profil->code] = ['module' => $module->id(), 'profil' => $profil];
                }
            }
        }

        return $profils;
    }

    /** @return list<\Blobora\Core\Domain\Evenements\DestinationInterface> */
    public function destinations(Container $conteneur): array
    {
        $destinations = [];
        foreach ($this->actifs() as $module) {
            array_push($destinations, ...$module->destinations($conteneur));
        }

        return $destinations;
    }

    /** @return list<\Blobora\Core\Domain\Listes\ReferencesListesInterface> */
    public function referencesListes(Container $conteneur): array
    {
        $references = [];
        foreach ($this->actifs() as $module) {
            array_push($references, ...$module->referencesListes($conteneur));
        }

        return $references;
    }

    /**
     * Gabarits des modules actifs, exposés sous « @<id> ».
     *
     * @return array<string, string>
     */
    public function dossiersTemplates(): array
    {
        $dossiers = [];
        foreach ($this->actifs() as $module) {
            $dossier = $module->dossierTemplates();
            if (null !== $dossier) {
                $dossiers[$module->id()] = $dossier;
            }
        }

        return $dossiers;
    }

    /**
     * Dossiers d'aide en ligne des modules.
     *
     * @return array<string, string> module => dossier ; modules actifs seulement, sauf $tous
     */
    public function dossiersAide(bool $tous = false): array
    {
        $dossiers = [];
        foreach ($tous ? array_values($this->disponibles) : $this->actifs() as $module) {
            $dossier = $module->dossierAide();
            if (null !== $dossier) {
                $dossiers[$module->id()] = $dossier;
            }
        }

        return $dossiers;
    }

    /** @return array<string, string> composant => dossier de migrations, modules actifs seulement */
    public function dossiersMigrations(): array
    {
        $dossiers = [];
        foreach ($this->actifs() as $module) {
            $dossier = $module->dossierMigrations();
            if (null !== $dossier) {
                $dossiers[$module->id()] = $dossier;
            }
        }

        return $dossiers;
    }
}
