<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Aide\Http;

use PortailAsso\Core\Domain\Aide\SourcesAide;
use PortailAsso\Core\Domain\Securite\PermissionsNoyau;
use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Modules\Aide\Domain\Article;
use PortailAsso\Modules\Aide\Service\FournisseurAide;

/**
 * Centre d'aide (/aide), pages d'un composant et d'un article, panneau de
 * l'écran courant (modules/aide/SPECIFICATION.md §3.1, §3.2). Un article
 * invisible pour la personne — module décoché, rôle insuffisant — répond 404.
 */
final class AideController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly FournisseurAide $aide,
        private readonly RouteCollection $routes,
        private readonly Policy $policy,
        private readonly SourcesAide $sources,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function index(Request $requete): Response
    {
        return $this->vues->reponse('@aide/index.html.twig', ['composants' => $this->composants($this->utilisateur($requete))], $requete);
    }

    public function composant(Request $requete, string $composant): Response
    {
        $utilisateur = $this->utilisateur($requete);
        if ('modules' === $requete->query('depuis') && 'core' !== $composant && !\in_array($composant, $this->aide->actifs(), true)) {
            return $this->presentation($requete, $composant, $utilisateur);
        }
        $rubriques = $this->aide->catalogue()->parRubrique($composant, $this->aide->actifs(), $utilisateur->role);
        if ([] === $rubriques) {
            throw HttpException::introuvable();
        }

        return $this->vues->reponse('@aide/composant.html.twig', [
            'composant' => $this->descriptif($composant),
            'rubriques' => array_map(fn (array $r): array => ['code' => $r['code'], 'titre' => $r['titre'], 'resume' => $r['resume'], 'articles' => array_map($this->resume(...), $r['articles'])], $rubriques),
            'composants' => $this->composants($utilisateur),
        ], $requete);
    }

    public function articleRacine(Request $requete, string $composant, string $article): Response
    {
        return $this->page($requete, $composant.'.'.$article);
    }

    public function article(Request $requete, string $composant, string $rubrique, string $article): Response
    {
        return $this->page($requete, $composant.'.'.$rubrique.'.'.$article);
    }

    /** Fragment du panneau latéral (sans gabarit de page), chargé par aide.js. */
    public function panneau(Request $requete): Response
    {
        $utilisateur = $this->utilisateur($requete);
        $route = \is_string($requete->query('route')) ? $requete->query('route') : null;
        $composant = \is_string($requete->query('composant')) ? $requete->query('composant') : null;
        $cible = $this->aide->pourEcran($utilisateur, $route, $composant);
        $contexte = ['article' => null, 'composant' => null, 'articles' => [], 'composants' => []];
        if (null !== $cible['article']) {
            $article = $cible['article'];
            $contexte['article'] = $this->detail($article, $utilisateur);
            $contexte['articles'] = array_map($this->resume(...), \array_slice(array_values(array_filter(
                $this->aide->catalogue()->visibles($this->aide->actifs(), $utilisateur->role, $article->composant),
                static fn (Article $a): bool => $a->cle !== $article->cle,
            )), 0, 5));
            $contexte['composant'] = $this->descriptif($article->composant);
        } elseif (null !== $cible['composant']) {
            $contexte['composant'] = $this->descriptif($cible['composant']);
            $contexte['articles'] = array_map($this->resume(...), $this->aide->catalogue()->visibles($this->aide->actifs(), $utilisateur->role, $cible['composant']));
        } else {
            $contexte['composants'] = $this->composants($utilisateur);
        }

        return $this->vues->reponse('@aide/panneau.html.twig', $contexte, $requete)
            ->avecEntete('Cache-Control', 'private, no-store');
    }

    /** Image d'un article (dossier images/ de l'aide d'un composant actif). */
    public function image(Request $requete, string $composant, string $fichier): Response
    {
        $dossier = $this->sources->actives()[$composant] ?? null;
        if (null === $dossier) {
            throw HttpException::introuvable();
        }
        $langue = is_dir($dossier.'/'.$this->traducteur->langue()) ? $this->traducteur->langue() : 'fr';
        $chemin = $dossier.'/'.$langue.'/images/'.$fichier;
        if (str_contains($fichier, '..') || !is_file($chemin)) {
            throw HttpException::introuvable();
        }
        $type = match (strtolower(pathinfo($fichier, PATHINFO_EXTENSION))) {
            'webp' => 'image/webp',
            'png' => 'image/png',
            default => 'image/jpeg',
        };

        return (new Response((string) file_get_contents($chemin), 200))
            ->avecEntete('Content-Type', $type)
            ->avecEntete('Cache-Control', 'private, max-age=86400')
            ->avecEntete('X-Content-Type-Options', 'nosniff');
    }

    /**
     * Présentation d'un module **inactif**, pour décider de l'activer (docs/specifications/modules.md §5.6) :
     * réservée à qui gère les modules, ouverte depuis la page Modules. Seuls `_composant.md`, l'article
     * `presentation` et les titres des articles sont montrés ; le centre d'aide, la recherche et la FAQ
     * continuent d'ignorer le module.
     */
    private function presentation(Request $requete, string $composant, Utilisateur $utilisateur): Response
    {
        $catalogue = $this->aide->catalogue();
        if (!$this->policy->autorise($utilisateur, PermissionsNoyau::MODULES_GERER) || !isset($catalogue->composants[$composant])) {
            throw HttpException::introuvable();
        }
        $article = $catalogue->article($composant.'.presentation');
        $segments = [];
        foreach ($article->segments ?? [] as $segment) {
            if ([] === array_diff($segment['modules'], ['core', $composant, ...$this->aide->actifs()])) {
                // Liens internes : ceux vers des articles visibles restent des liens, les autres deviennent du texte.
                $segments[] = ['encadre' => $segment['encadre'], 'html' => $this->aide->resoudreLiens($segment['html'], $utilisateur)];
            }
        }
        $titres = [];
        foreach ($catalogue->articles as $a) {
            if ($a->composant === $composant && !$a->brouillon && $a->cle !== $composant.'.presentation' && $utilisateur->role->inclut($a->roleMin)) {
                $titres[] = $a->titre;
            }
        }

        return $this->vues->reponse('@aide/presentation.html.twig', [
            'composant' => $this->descriptif($composant),
            'article' => ['segments' => $segments],
            'titres' => $titres,
        ], $requete);
    }

    private function page(Request $requete, string $cle): Response
    {
        $utilisateur = $this->utilisateur($requete);
        $article = $this->aide->article($utilisateur, $cle) ?? throw HttpException::introuvable();
        $voisins = $this->aide->catalogue()->visibles($this->aide->actifs(), $utilisateur->role, $article->composant);
        $position = (int) array_search($article->cle, array_map(static fn (Article $a): string => $a->cle, $voisins), true);

        return $this->vues->reponse('@aide/article.html.twig', [
            'article' => $this->detail($article, $utilisateur),
            'composant' => $this->descriptif($article->composant),
            'rubriques' => array_map(fn (array $r): array => ['titre' => $r['titre'], 'articles' => array_map($this->resume(...), $r['articles'])],
                $this->aide->catalogue()->parRubrique($article->composant, $this->aide->actifs(), $utilisateur->role)),
            'precedent' => $position > 0 ? $this->resume($voisins[$position - 1]) : null,
            'suivant' => isset($voisins[$position + 1]) ? $this->resume($voisins[$position + 1]) : null,
        ], $requete);
    }

    /** @return array<string, mixed> */
    private function detail(Article $article, Utilisateur $utilisateur): array
    {
        $actifs = $this->aide->actifs();
        $segments = [];
        foreach ($article->segments as $segment) {
            if ([] !== array_diff($segment['modules'], ['core', ...$actifs])) {
                continue;
            }
            $segments[] = ['encadre' => $segment['encadre'], 'html' => $this->aide->resoudreLiens($segment['html'], $utilisateur)];
        }
        $voirAussi = [];
        foreach ($article->voirAussi as $cle) {
            $autre = $this->aide->article($utilisateur, $cle);
            if (null !== $autre) {
                $voirAussi[] = $this->resume($autre);
            }
        }
        $rubrique = null === $article->rubrique ? null : ($this->aide->catalogue()->rubriques[$article->composant][$article->rubrique]['titre'] ?? null);

        return $this->resume($article) + [
            'rubrique' => $rubrique,
            'segments' => $segments,
            'sommaire' => $article->sommaire,
            'voir_aussi' => $voirAussi,
            'ecran' => $this->ecran($article, $utilisateur),
            'reserve' => $article->roleMin->rang() > 2 ? $article->roleMin->value : null,
        ];
    }

    /** @return array{cle: string, titre: string, resume: string, url: string, type: string} */
    private function resume(Article $article): array
    {
        return ['cle' => $article->cle, 'titre' => $article->titre, 'resume' => $article->resume, 'url' => $article->url(), 'type' => $article->type];
    }

    /** Bouton « Ouvrir l'écran concerné » : la première route exacte, sans paramètre, permise à la personne. */
    private function ecran(Article $article, Utilisateur $utilisateur): ?string
    {
        foreach ($article->routes as $nom) {
            if (str_ends_with($nom, '*') || !$this->routes->aNom($nom)) {
                continue;
            }
            $route = $this->routes->parNom($nom);
            if (str_contains($route->motif(), '{') || !\in_array('GET', $route->methodes(), true)) {
                continue;
            }
            if (null === $route->permission() || $this->policy->autorise($utilisateur, $route->permission())) {
                return $route->motif();
            }
        }

        return null;
    }

    /** @return array{id: string, titre: string, resume: string, icone: string, url: string} */
    private function descriptif(string $composant): array
    {
        $d = $this->aide->catalogue()->composants[$composant] ?? ['titre' => $composant, 'resume' => '', 'icone' => ''];

        return ['id' => $composant, 'titre' => $d['titre'], 'resume' => $d['resume'], 'icone' => $d['icone'], 'url' => '/aide/'.$composant];
    }

    /** @return list<array<string, mixed>> composants qui ont de l'aide visible, avec leurs premiers articles */
    private function composants(Utilisateur $utilisateur): array
    {
        $parComposant = [];
        foreach ($this->aide->catalogue()->visibles($this->aide->actifs(), $utilisateur->role) as $article) {
            $parComposant[$article->composant][] = $article;
        }
        $resultat = [];
        foreach ($parComposant as $composant => $articles) {
            $resultat[] = $this->descriptif($composant) + [
                'nombre' => \count($articles),
                'articles' => array_map($this->resume(...), \array_slice($articles, 0, 4)),
            ];
        }

        return $resultat;
    }
}
