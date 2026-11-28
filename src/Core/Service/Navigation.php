<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Securite\PermissionsNoyau;
use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;

/**
 * Navigation par espaces (ADR 0026) : Accueil, puis un espace par module actif
 * (et l'espace Tiers du noyau), puis Administration. Le noyau ne nomme aucun
 * module : tout vient des déclarations `espace()` et `menu()`. Seules les
 * entrées dont l'utilisateur a la permission sont rendues — masquer n'est pas
 * protéger, chaque route vérifie elle-même ses droits.
 */
final class Navigation
{
    public const URL_ADMINISTRATION = '/admin';

    /** Espaces montrés dans la barre du bas du téléphone, entre Accueil et Ajouter. */
    public const ESPACES_BARRE = 2;

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly RouteCollection $routes,
        private readonly Policy $policy,
        private readonly Container $conteneur,
    ) {
    }

    /**
     * @return array{
     *     espaces: list<array{id: string, libelle: string, libelle_court: string, icone: string, url: string, externe: bool, actif: bool, entrees: list<array{libelle: string, url: string, actif: bool}>}>,
     *     barre: list<array{id: string, libelle: string, libelle_court: string, icone: string, url: string, externe: bool, actif: bool, entrees: list<array{libelle: string, url: string, actif: bool}>}>,
     *     administration: ?array{url: string, actif: bool},
     *     fil: list<array{libelle: string, url: ?string}>,
     *     recherche: bool,
     *     ajouter: bool
     * }
     */
    public function construire(?Utilisateur $utilisateur, string $chemin = '/', ?string $composant = null): array
    {
        $vide = ['espaces' => [], 'barre' => [], 'administration' => null, 'fil' => [], 'recherche' => false, 'ajouter' => false];
        if (null === $utilisateur || $utilisateur->doitChangerMotDePasse) {
            return $vide;
        }

        $sections = $this->administration($utilisateur);
        $surAdministration = self::estAdministration($chemin) || [] !== array_filter($this->modules->menu(),
            static fn (array $e): bool => 'administration' === ($e['section'] ?? '') && isset($e['prefixe']) && str_starts_with($chemin, $e['prefixe']));
        $espaces = [];
        $priorites = [];
        foreach ($this->espacesVisibles($utilisateur) as $espace) {
            $priorites[$espace['id']] = $espace['barre'];
            $actif = !$surAdministration && ($chemin === $espace['url'] || ($espace['module'] && $composant === $espace['id'] && '/' !== $chemin)
                || self::correspond($chemin, $espace['url']) || [] !== array_filter($espace['entrees'], static fn (array $e): bool => self::correspond($chemin, $e['url'])));
            $entrees = self::marquerActive($espace['entrees'], $actif ? $chemin : null);
            $espaces[] = ['id' => $espace['id'], 'libelle' => $espace['libelle'], 'libelle_court' => $espace['libelle_court'], 'icone' => $espace['icone'], 'url' => $espace['url'],
                'externe' => $espace['externe'], 'actif' => $actif, 'entrees' => $entrees];
        }

        $administration = [] === $sections ? null : ['url' => self::URL_ADMINISTRATION, 'actif' => $surAdministration];

        // Barre du bas du téléphone : les deux espaces les plus prioritaires ; les autres sont dans « Plus ».
        $barre = $espaces;
        usort($barre, static fn (array $a, array $b): int => $priorites[$a['id']] <=> $priorites[$b['id']]);

        return [
            'espaces' => $espaces,
            'barre' => \array_slice($barre, 0, self::ESPACES_BARRE),
            'administration' => $administration,
            'fil' => $this->fil($chemin, $espaces, $surAdministration ? $sections : []),
            'recherche' => [] !== $this->sourcesRecherche($utilisateur),
            'ajouter' => [] !== $this->actionsRapides($utilisateur),
        ];
    }

    /**
     * Cartes de la page Administration, par section ; une section sans carte visible disparaît.
     *
     * @return list<array{titre: string, cartes: list<array{libelle: string, resume: ?string, url: string, icone: string, prefixe?: ?string}>}>
     */
    public function administration(Utilisateur $utilisateur): array
    {
        if (!$this->policy->autorise($utilisateur, PermissionsNoyau::ADMINISTRATION_ACCEDER)) {
            return [];
        }
        $sections = [
            'personnes' => [
                [PermissionsNoyau::UTILISATEURS_GERER, 'utilisateurs', '/admin/utilisateurs', '👤'],
                [PermissionsNoyau::GROUPES_GERER, 'groupes', '/admin/groupes', '👥'],
                [PermissionsNoyau::APPLICATIONS_GERER, 'applications', '/admin/applications', '🔗'],
                [PermissionsNoyau::TIERS_ANONYMISER, 'anonymiser', '/tiers/a-anonymiser', '🕶'],
            ],
            'espaces' => [],
            'donnees' => [
                [PermissionsNoyau::LISTES_GERER, 'listes', '/admin/listes', '📋'],
                [PermissionsNoyau::CHAMPS_GERER, 'champs', '/admin/champs', '🧩'],
                [PermissionsNoyau::CORBEILLE_GERER, 'corbeille', '/corbeille', '🗑'],
                [PermissionsNoyau::JOURNAL_CONSULTER, 'journal', '/admin/journal', '📜'],
            ],
            'portail' => [
                [PermissionsNoyau::PARAMETRES_GERER, 'parametres', '/admin/parametres', '⚙'],
                [PermissionsNoyau::PARAMETRES_GERER, 'public', '/admin/public', '🌐'],
                [PermissionsNoyau::MAINTENANCE_GERER, 'maintenance', '/admin/maintenance', '🔧'],
                [PermissionsNoyau::DEMO_GERER, 'demo', '/admin/demo', '🧪'],
            ],
        ];
        $resultat = [];
        foreach ($sections as $section => $cartes) {
            $visibles = [];
            foreach ($cartes as [$permission, $code, $url, $icone]) {
                if ($this->policy->autorise($utilisateur, $permission)) {
                    $visibles[] = ['libelle' => 'core.administration.cartes.'.$code.'.titre', 'resume' => 'core.administration.cartes.'.$code.'.resume', 'url' => $url, 'icone' => $icone];
                }
            }
            if ('espaces' === $section) {
                $visibles = $this->reglagesDesModules($utilisateur);
            }
            if ([] !== $visibles) {
                $resultat[] = ['titre' => 'core.administration.sections.'.$section, 'cartes' => $visibles];
            }
        }

        return $resultat;
    }

    /**
     * Actions rapides visibles (accueil, bouton « Ajouter » du téléphone).
     *
     * @return list<array{libelle: string, url: string, icone: string}>
     */
    public function actionsRapides(Utilisateur $utilisateur): array
    {
        $actions = [];
        foreach ($this->modules->actionsRapides() as $action) {
            $url = $this->url($utilisateur, $action);
            if (null !== $url) {
                $actions[] = ['libelle' => $action['libelle'], 'url' => $url, 'icone' => $action['icone'] ?? '', 'module' => $action['module']];
            }
        }
        if ($this->policy->autorise($utilisateur, PermissionsNoyau::TIERS_CREER)) {
            $actions[] = ['libelle' => 'core.accueil.actions.nouveau_tiers', 'url' => '/tiers/nouveau', 'icone' => '👥', 'module' => null];
        }

        return $actions;
    }

    /** @return list<\PortailAsso\Core\Kernel\Module\RechercheInterface> sources que l'utilisateur peut interroger */
    public function sourcesRecherche(Utilisateur $utilisateur): array
    {
        $sources = [$this->conteneur->get(RechercheTiers::class), ...$this->modules->recherches($this->conteneur)];

        return array_values(array_filter($sources, fn ($s): bool => null === $s->permission() || $this->policy->autorise($utilisateur, $s->permission())));
    }

    public static function estAdministration(string $chemin): bool
    {
        return self::correspond($chemin, self::URL_ADMINISTRATION) || self::correspond($chemin, '/corbeille');
    }

    /**
     * @return list<array{id: string, libelle: string, libelle_court: string, icone: string, url: string, externe: bool, module: bool, ordre: int, barre: int, entrees: list<array{libelle: string, url: string}>}>
     */
    private function espacesVisibles(Utilisateur $utilisateur): array
    {
        $declares = [];
        foreach ($this->modules->espaces() as $espace) {
            $declares[$espace['id']] = $espace;
        }
        $espaces = [];
        foreach ($this->modules->actifs() as $module) {
            $id = $module->id();
            $declare = $declares[$id] ?? ['libelle' => $module->libelle(), 'libelle_court' => $module->libelle(), 'icone' => '', 'ordre' => 100, 'route' => null, 'externe' => false, 'barre' => 100];
            $entrees = [];
            foreach ($this->modules->menu() as $entree) {
                if ($entree['module'] !== $id || 'administration' === ($entree['section'] ?? 'espace')) {
                    continue;
                }
                $url = $this->url($utilisateur, $entree);
                if (null !== $url) {
                    $entrees[] = ['libelle' => $entree['libelle'], 'url' => $url];
                }
            }
            $tableauDeBord = [] !== array_filter($this->modules->widgetsDe($id, $this->conteneur),
                fn ($w): bool => null === $w->permission() || $this->policy->autorise($utilisateur, $w->permission()));
            if ($tableauDeBord) {
                array_unshift($entrees, ['libelle' => 'core.navigation.tableau_de_bord', 'url' => '/espaces/'.$id]);
            }
            $url = null !== $declare['route'] ? $this->url($utilisateur, ['route' => $declare['route']]) : ($entrees[0]['url'] ?? null);
            if (null === $url) {
                continue;
            }
            // Une entrée unique qui mène au même endroit que l'espace n'a pas besoin d'être répétée.
            if (1 === \count($entrees) && $entrees[0]['url'] === $url || $declare['externe']) {
                $entrees = [];
            }
            $espaces[] = ['id' => $id, 'libelle' => $declare['libelle'], 'libelle_court' => $declare['libelle_court'], 'icone' => $declare['icone'], 'url' => $url, 'externe' => $declare['externe'],
                'module' => true, 'ordre' => $declare['ordre'], 'barre' => $declare['barre'], 'entrees' => $entrees];
        }
        if ($this->policy->autorise($utilisateur, PermissionsNoyau::TIERS_CONSULTER)) {
            $espaces[] = ['id' => 'tiers', 'libelle' => 'core.navigation.tiers', 'libelle_court' => 'core.navigation.tiers', 'icone' => '👥', 'url' => '/tiers', 'externe' => false, 'module' => false, 'ordre' => 80, 'barre' => 80, 'entrees' => []];
        }
        usort($espaces, static fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);

        return $espaces;
    }

    /** @return list<array{libelle: string, resume: ?string, url: string, icone: string, prefixe: ?string}> */
    private function reglagesDesModules(Utilisateur $utilisateur): array
    {
        $cartes = [];
        foreach ($this->modules->menu() as $entree) {
            if ('administration' !== ($entree['section'] ?? 'espace')) {
                continue;
            }
            $url = $this->url($utilisateur, $entree);
            if (null !== $url) {
                $cartes[] = ['libelle' => $entree['libelle'], 'resume' => $entree['resume'] ?? null, 'url' => $url, 'icone' => $entree['icone'] ?? '⚙', 'prefixe' => $entree['prefixe'] ?? null, 'module' => $entree['module']];
            }
        }

        return $cartes;
    }

    /** @param array{route: string, permission?: string} $entree */
    private function url(Utilisateur $utilisateur, array $entree): ?string
    {
        if (isset($entree['permission']) && !$this->policy->autorise($utilisateur, $entree['permission'])) {
            return null;
        }
        if (!$this->routes->aNom($entree['route'])) {
            return null;
        }
        $route = $this->routes->parNom($entree['route']);
        if (null !== $route->permission() && !$this->policy->autorise($utilisateur, $route->permission())) {
            return null;
        }
        try {
            return $this->routes->url($entree['route']);
        } catch (\InvalidArgumentException) {
            return null; // Route à paramètres : pas de lien direct.
        }
    }

    /**
     * @param list<array{libelle: string, url: string}> $entrees
     *
     * @return list<array{libelle: string, url: string, actif: bool}>
     */
    private static function marquerActive(array $entrees, ?string $chemin): array
    {
        $meilleure = null;
        if (null !== $chemin) {
            foreach ($entrees as $i => $entree) {
                if (self::correspond($chemin, $entree['url']) && (null === $meilleure || \strlen($entree['url']) > \strlen($entrees[$meilleure]['url']))) {
                    $meilleure = $i;
                }
            }
        }

        return array_map(static fn (int $i, array $e): array => $e + ['actif' => $i === $meilleure], array_keys($entrees), $entrees);
    }

    /**
     * Fil d'Ariane : Accueil › espace (ou Administration) › page ; le dernier élément n'a pas de lien.
     *
     * @param list<array{libelle: string, url: string, actif: bool, entrees: list<array{libelle: string, url: string, actif: bool}>}> $espaces
     * @param list<array{titre: string, cartes: list<array{libelle: string, resume: ?string, url: string, icone: string, prefixe?: ?string}>}> $sections
     *
     * @return list<array{libelle: string, url: ?string}>
     */
    private function fil(string $chemin, array $espaces, array $sections): array
    {
        if ('/' === $chemin) {
            return [];
        }
        $fil = [['libelle' => 'core.navigation.accueil', 'url' => '/']];
        if ([] !== $sections) {
            $fil[] = ['libelle' => 'core.navigation.administration', 'url' => self::URL_ADMINISTRATION];
            $meilleure = null;
            foreach ($sections as $section) {
                foreach ($section['cartes'] as $carte) {
                    $trouvee = self::correspond($chemin, $carte['url']) || (null !== ($carte['prefixe'] ?? null) && str_starts_with($chemin, $carte['prefixe']));
                    if ($trouvee && (null === $meilleure || \strlen($carte['url']) > \strlen($meilleure['url']))) {
                        $meilleure = $carte;
                    }
                }
            }
            if (null !== $meilleure) {
                $fil[] = ['libelle' => $meilleure['libelle'], 'url' => $meilleure['url']];
            }
        } else {
            foreach ($espaces as $espace) {
                if (!$espace['actif']) {
                    continue;
                }
                $fil[] = ['libelle' => $espace['libelle'], 'url' => $espace['url']];
                foreach ($espace['entrees'] as $entree) {
                    if ($entree['actif'] && $entree['url'] !== $espace['url']) {
                        $fil[] = ['libelle' => $entree['libelle'], 'url' => $entree['url']];
                    }
                }
            }
        }
        if (1 === \count($fil)) {
            return [];
        }
        // La page courante n'est pas un lien (RGAA : aria-current sur le dernier élément).
        $dernier = \count($fil) - 1;
        if ($fil[$dernier]['url'] === $chemin) {
            $fil[$dernier]['url'] = null;
        }

        return $fil;
    }

    private static function correspond(string $chemin, string $url): bool
    {
        return $chemin === $url || ('/' !== $url && str_starts_with($chemin, rtrim($url, '/').'/'));
    }
}
