<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Http;

/**
 * Table de routage. Les modules y déclarent leurs routes via Module::routes().
 * Les groupes appliquent un préfixe, des middlewares et un composant à un ensemble de routes.
 */
final class RouteCollection
{
    /** @var list<Route> */
    private array $routes = [];

    /** @var array<string, Route> */
    private array $parNom = [];

    private string $prefixe = '';

    /** @var list<class-string<MiddlewareInterface>|MiddlewareInterface> */
    private array $middlewaresGroupe = [];

    private string $composant = 'core';

    /**
     * @param list<string>|string $methodes
     * @param array{0: class-string, 1: string}|\Closure $gestionnaire
     * @param array{nom?: string, middlewares?: list<class-string<MiddlewareInterface>|MiddlewareInterface>, permission?: string, public?: bool} $options
     */
    public function ajouter(array|string $methodes, string $motif, array|\Closure $gestionnaire, array $options = []): Route
    {
        $methodes = array_map('strtoupper', (array) $methodes);
        if (in_array('GET', $methodes, true) && !in_array('HEAD', $methodes, true)) {
            $methodes[] = 'HEAD';
        }
        $route = new Route(
            array_values($methodes),
            Request::normaliserChemin($this->prefixe.$motif),
            $gestionnaire,
            $options['nom'] ?? null,
            [...$this->middlewaresGroupe, ...($options['middlewares'] ?? [])],
            $options['permission'] ?? null,
            $this->composant,
            $options['public'] ?? false,
            $options['sans_csrf'] ?? false,
        );
        $this->routes[] = $route;
        if (null !== $route->nom()) {
            if (isset($this->parNom[$route->nom()])) {
                throw new \LogicException(sprintf('Le nom de route "%s" est déjà utilisé.', $route->nom()));
            }
            $this->parNom[$route->nom()] = $route;
        }

        return $route;
    }

    /**
     * @param array{0: class-string, 1: string}|\Closure $gestionnaire
     * @param array{nom?: string, middlewares?: list<class-string<MiddlewareInterface>|MiddlewareInterface>, permission?: string, public?: bool} $options
     */
    public function get(string $motif, array|\Closure $gestionnaire, array $options = []): Route
    {
        return $this->ajouter('GET', $motif, $gestionnaire, $options);
    }

    /**
     * @param array{0: class-string, 1: string}|\Closure $gestionnaire
     * @param array{nom?: string, middlewares?: list<class-string<MiddlewareInterface>|MiddlewareInterface>, permission?: string, public?: bool} $options
     */
    public function post(string $motif, array|\Closure $gestionnaire, array $options = []): Route
    {
        return $this->ajouter('POST', $motif, $gestionnaire, $options);
    }

    /**
     * @param array{0: class-string, 1: string}|\Closure $gestionnaire
     * @param array{nom?: string, middlewares?: list<class-string<MiddlewareInterface>|MiddlewareInterface>, permission?: string, public?: bool} $options
     */
    public function put(string $motif, array|\Closure $gestionnaire, array $options = []): Route
    {
        return $this->ajouter('PUT', $motif, $gestionnaire, $options);
    }

    /**
     * @param array{0: class-string, 1: string}|\Closure $gestionnaire
     * @param array{nom?: string, middlewares?: list<class-string<MiddlewareInterface>|MiddlewareInterface>, permission?: string, public?: bool} $options
     */
    public function patch(string $motif, array|\Closure $gestionnaire, array $options = []): Route
    {
        return $this->ajouter('PATCH', $motif, $gestionnaire, $options);
    }

    /**
     * @param array{0: class-string, 1: string}|\Closure $gestionnaire
     * @param array{nom?: string, middlewares?: list<class-string<MiddlewareInterface>|MiddlewareInterface>, permission?: string, public?: bool} $options
     */
    public function delete(string $motif, array|\Closure $gestionnaire, array $options = []): Route
    {
        return $this->ajouter('DELETE', $motif, $gestionnaire, $options);
    }

    /**
     * @param list<class-string<MiddlewareInterface>|MiddlewareInterface> $middlewares
     * @param callable(self): void $definition
     */
    public function groupe(string $prefixe, callable $definition, array $middlewares = [], ?string $composant = null): void
    {
        $sauvegarde = [$this->prefixe, $this->middlewaresGroupe, $this->composant];
        $this->prefixe .= $prefixe;
        $this->middlewaresGroupe = [...$this->middlewaresGroupe, ...$middlewares];
        if (null !== $composant) {
            $this->composant = $composant;
        }
        try {
            $definition($this);
        } finally {
            [$this->prefixe, $this->middlewaresGroupe, $this->composant] = $sauvegarde;
        }
    }

    /** @return list<Route> */
    public function toutes(): array
    {
        return $this->routes;
    }

    public function parNom(string $nom): Route
    {
        return $this->parNom[$nom] ?? throw new \InvalidArgumentException(sprintf('Route "%s" inconnue.', $nom));
    }

    public function aNom(string $nom): bool
    {
        return isset($this->parNom[$nom]);
    }

    /** @param array<string, string|int> $parametres */
    public function url(string $nom, array $parametres = []): string
    {
        return $this->parNom($nom)->generer($parametres);
    }

    /**
     * @return array{0: Route, 1: array<string, string>}
     *
     * @throws HttpException 404 si aucun motif ne correspond, 405 si le chemin existe pour d'autres méthodes
     */
    public function resoudre(string $methode, string $chemin): array
    {
        $methodesPossibles = [];
        foreach ($this->routes as $route) {
            $parametres = $route->correspond($chemin);
            if (null === $parametres) {
                continue;
            }
            if (in_array($methode, $route->methodes(), true)) {
                return [$route, $parametres];
            }
            $methodesPossibles = [...$methodesPossibles, ...$route->methodes()];
        }
        if ([] !== $methodesPossibles) {
            throw HttpException::methodeNonAutorisee(array_values(array_unique($methodesPossibles)));
        }

        throw HttpException::introuvable();
    }
}
