<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Aide\Service;

use PortailAsso\Core\Domain\Aide\FournisseurAideInterface;
use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Modules\Aide\Domain\Article;
use PortailAsso\Modules\Aide\Domain\Catalogue;
use PortailAsso\Modules\Aide\Permissions;

/**
 * Ce que voit un utilisateur : l'aide des composants actifs, à hauteur de son
 * rôle (modules/aide/SPECIFICATION.md §4.3). Remplace AucuneAide du noyau
 * quand le module Aide est actif.
 */
final class FournisseurAide implements FournisseurAideInterface
{
    public function __construct(
        private readonly CatalogueAide $catalogue,
        private readonly ModuleRegistry $modules,
        private readonly Policy $policy,
    ) {
    }

    public function peutConsulter(?Utilisateur $utilisateur): bool
    {
        return null !== $utilisateur && $this->policy->autorise($utilisateur, Permissions::CONSULTER);
    }

    public function catalogue(): Catalogue
    {
        return $this->catalogue->catalogue();
    }

    /** @return list<string> */
    public function actifs(): array
    {
        return $this->modules->idsActifs();
    }

    public function contexte(?Utilisateur $utilisateur, ?string $route, ?string $composant): ?array
    {
        if (null === $utilisateur || !$this->peutConsulter($utilisateur)) {
            return null;
        }
        $cible = $this->pourEcran($utilisateur, $route, $composant);
        $panneau = '/aide/panneau?'.http_build_query(array_filter(['route' => $route, 'composant' => $composant], static fn (?string $v): bool => null !== $v && '' !== $v));
        if (null !== $cible['article']) {
            return ['url' => $cible['article']->url(), 'panneau' => $panneau, 'titre' => $cible['article']->titre];
        }
        if (null !== $cible['composant']) {
            return ['url' => '/aide/'.$cible['composant'], 'panneau' => $panneau, 'titre' => $this->catalogue()->composants[$cible['composant']]['titre'] ?? null];
        }

        return ['url' => '/aide', 'panneau' => $panneau, 'titre' => null];
    }

    public function centre(?Utilisateur $utilisateur): ?string
    {
        return null !== $utilisateur && $this->peutConsulter($utilisateur) ? '/aide' : null;
    }

    public function url(?Utilisateur $utilisateur, string $cle): ?string
    {
        $article = null === $utilisateur ? null : $this->article($utilisateur, $cle);

        return $article?->url();
    }

    /** Article visible pour cet utilisateur, ou null (inconnu, module décoché, rôle insuffisant, brouillon). */
    public function article(Utilisateur $utilisateur, string $cle): ?Article
    {
        $article = $this->catalogue()->article($cle);

        return null !== $article && Catalogue::visible($article, $this->actifs(), $utilisateur->role) ? $article : null;
    }

    /**
     * L'aide d'un écran : l'article dont les routes correspondent le mieux à la
     * route courante ; à défaut, le composant de l'écran s'il a de l'aide visible.
     *
     * @return array{article: ?Article, composant: ?string}
     */
    public function pourEcran(Utilisateur $utilisateur, ?string $route, ?string $composant): array
    {
        $meilleur = null;
        $score = 0;
        if (null !== $route && '' !== $route) {
            foreach ($this->catalogue()->visibles($this->actifs(), $utilisateur->role) as $article) {
                $s = $article->correspondance($route);
                if ($s > $score) {
                    [$meilleur, $score] = [$article, $s];
                }
            }
        }
        if (null !== $meilleur) {
            return ['article' => $meilleur, 'composant' => $meilleur->composant];
        }
        if (null !== $composant && [] !== $this->catalogue()->visibles($this->actifs(), $utilisateur->role, $composant)) {
            return ['article' => null, 'composant' => $composant];
        }

        return ['article' => null, 'composant' => null];
    }

    /**
     * Liens « aide:clé » du HTML compilé : vers l'article s'il est visible,
     * sinon simple texte — jamais de lien mort vers l'aide d'un module décoché.
     */
    public function resoudreLiens(string $html, Utilisateur $utilisateur): string
    {
        return (string) preg_replace_callback('#<a href="aide:([a-z0-9_.-]+)"[^>]*>(.*?)</a>#s', function (array $m) use ($utilisateur): string {
            $url = $this->url($utilisateur, $m[1]);

            return null === $url ? $m[2] : '<a href="'.$url.'">'.$m[2].'</a>';
        }, $html);
    }
}
