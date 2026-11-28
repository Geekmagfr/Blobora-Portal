<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Aide\Domain;

use PortailAsso\Core\Domain\Securite\Role;

/**
 * Toute l'aide compilée, modules inactifs compris : le filtrage se fait à la
 * lecture (modules/aide/SPECIFICATION.md §4.3). Réactiver un module fait donc
 * réapparaître son aide sans recompiler.
 */
final class Catalogue
{
    /**
     * @param array<string, array{titre: string, resume: string, icone: string, ordre: int}> $composants
     * @param array<string, array<string, array{titre: string, resume: string, ordre: int}>> $rubriques composant => code => rubrique
     * @param array<string, Article> $articles clé => article
     * @param list<string> $erreurs problèmes relevés à la compilation (fichier : message)
     */
    public function __construct(
        public readonly string $signature,
        public readonly array $composants,
        public readonly array $rubriques,
        public readonly array $articles,
        public readonly array $erreurs = [],
    ) {
    }

    /**
     * Règles de visibilité : composant actif, modules requis actifs, rôle suffisant, publié.
     *
     * @param list<string> $actifs composants actifs (« core » l'est toujours)
     */
    public static function visible(Article $article, array $actifs, Role $role): bool
    {
        if ($article->brouillon || !$role->inclut($article->roleMin)) {
            return false;
        }
        foreach ([$article->composant, ...$article->requiert] as $composant) {
            if ('core' !== $composant && !\in_array($composant, $actifs, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $actifs
     *
     * @return list<Article> triés par composant, rubrique puis ordre
     */
    public function visibles(array $actifs, Role $role, ?string $composant = null): array
    {
        $articles = array_values(array_filter(
            $this->articles,
            static fn (Article $a): bool => (null === $composant || $a->composant === $composant) && self::visible($a, $actifs, $role),
        ));
        usort($articles, fn (Article $a, Article $b): int => [$this->ordreComposant($a->composant), $a->composant, $this->ordreRubrique($a), $a->ordre, $a->titre]
            <=> [$this->ordreComposant($b->composant), $b->composant, $this->ordreRubrique($b), $b->ordre, $b->titre]);

        return $articles;
    }

    /**
     * Articles visibles d'un composant, regroupés par rubrique (sans rubrique d'abord).
     *
     * @param list<string> $actifs
     *
     * @return list<array{code: ?string, titre: ?string, resume: ?string, articles: list<Article>}>
     */
    public function parRubrique(string $composant, array $actifs, Role $role): array
    {
        $groupes = [];
        foreach ($this->visibles($actifs, $role, $composant) as $article) {
            $code = $article->rubrique ?? '';
            if (!isset($groupes[$code])) {
                $rubrique = null === $article->rubrique ? null : ($this->rubriques[$composant][$article->rubrique] ?? null);
                $groupes[$code] = ['code' => $article->rubrique, 'titre' => $rubrique['titre'] ?? null, 'resume' => $rubrique['resume'] ?? null, 'articles' => []];
            }
            $groupes[$code]['articles'][] = $article;
        }

        return array_values($groupes);
    }

    public function article(string $cle): ?Article
    {
        return $this->articles[$cle] ?? null;
    }

    private function ordreComposant(string $composant): int
    {
        return $this->composants[$composant]['ordre'] ?? 1000;
    }

    private function ordreRubrique(Article $article): int
    {
        return null === $article->rubrique ? 0 : ($this->rubriques[$article->composant][$article->rubrique]['ordre'] ?? 1000);
    }

    /** @return array<string, mixed> */
    public function versTableau(): array
    {
        return [
            'signature' => $this->signature,
            'composants' => $this->composants,
            'rubriques' => $this->rubriques,
            'articles' => array_map(static fn (Article $a): array => $a->versTableau(), $this->articles),
            'erreurs' => $this->erreurs,
        ];
    }

    /** @param array<string, mixed> $t */
    public static function depuisTableau(array $t): self
    {
        $articles = [];
        foreach ((array) ($t['articles'] ?? []) as $cle => $article) {
            /** @var array<string, mixed> $article */
            $articles[(string) $cle] = Article::depuisTableau($article);
        }
        /** @var array<string, array{titre: string, resume: string, icone: string, ordre: int}> $composants */
        $composants = (array) ($t['composants'] ?? []);
        /** @var array<string, array<string, array{titre: string, resume: string, ordre: int}>> $rubriques */
        $rubriques = (array) ($t['rubriques'] ?? []);
        /** @var list<string> $erreurs */
        $erreurs = array_values((array) ($t['erreurs'] ?? []));

        return new self((string) ($t['signature'] ?? ''), $composants, $rubriques, $articles, $erreurs);
    }
}
