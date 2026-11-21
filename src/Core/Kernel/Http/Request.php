<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Http;

/**
 * Représentation immuable d'une requête HTTP entrante.
 * Les données du navigateur ne sont jamais considérées comme sûres : elles
 * sont exposées telles quelles et validées par les contrôleurs / services.
 */
final class Request
{
    /** @var array<string, mixed> */
    private array $attributs = [];

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, string> $entetes clés en minuscules
     * @param array<string, mixed> $cookies
     * @param array<string, mixed> $fichiers
     * @param array<string, mixed> $serveur
     */
    public function __construct(
        private readonly string $methode,
        private readonly string $chemin,
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $entetes = [],
        private readonly array $cookies = [],
        private readonly array $fichiers = [],
        private readonly array $serveur = [],
        private readonly string $corps = '',
    ) {
    }

    public static function depuisGlobales(): self
    {
        $serveur = $_SERVER;
        $uri = (string) ($serveur['REQUEST_URI'] ?? '/');
        $chemin = (string) (parse_url($uri, PHP_URL_PATH) ?? '/');

        $entetes = [];
        foreach ($serveur as $cle => $valeur) {
            if (str_starts_with((string) $cle, 'HTTP_')) {
                $nom = strtolower(str_replace('_', '-', substr((string) $cle, 5)));
                $entetes[$nom] = (string) $valeur;
            }
        }
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $cle => $nom) {
            if (isset($serveur[$cle])) {
                $entetes[$nom] = (string) $serveur[$cle];
            }
        }

        $methode = strtoupper((string) ($serveur['REQUEST_METHOD'] ?? 'GET'));
        // Surcharge de méthode pour les formulaires HTML (PUT/PATCH/DELETE), uniquement en POST.
        if ('POST' === $methode && isset($_POST['_methode'])) {
            $surcharge = strtoupper((string) $_POST['_methode']);
            if (in_array($surcharge, ['PUT', 'PATCH', 'DELETE'], true)) {
                $methode = $surcharge;
            }
        }

        return new self(
            $methode,
            self::normaliserChemin($chemin),
            $_GET,
            $_POST,
            $entetes,
            $_COOKIE,
            $_FILES,
            $serveur,
            (string) file_get_contents('php://input'),
        );
    }

    /**
     * Fabrique utilisée par les tests fonctionnels.
     *
     * @param array<string, mixed> $post
     * @param array<string, string> $entetes
     * @param array<string, string> $cookies
     * @param array<string, mixed> $serveur
     * @param array<string, mixed> $fichiers
     */
    public static function creer(string $methode, string $uri, array $post = [], array $entetes = [], array $cookies = [], array $serveur = [], array $fichiers = []): self
    {
        $parties = parse_url($uri);
        $query = [];
        if (isset($parties['query'])) {
            parse_str($parties['query'], $query);
        }
        $entetesNormalises = [];
        foreach ($entetes as $nom => $valeur) {
            $entetesNormalises[strtolower($nom)] = $valeur;
        }

        return new self(strtoupper($methode), self::normaliserChemin($parties['path'] ?? '/'), $query, $post, $entetesNormalises, $cookies, $fichiers, $serveur);
    }

    public static function normaliserChemin(string $chemin): string
    {
        $chemin = '/'.ltrim($chemin, '/');
        if (\strlen($chemin) > 1) {
            $chemin = rtrim($chemin, '/');
        }

        return $chemin;
    }

    public function methode(): string
    {
        return $this->methode;
    }

    public function chemin(): string
    {
        return $this->chemin;
    }

    public function estEcriture(): bool
    {
        return !in_array($this->methode, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    public function query(string $cle, mixed $defaut = null): mixed
    {
        return $this->query[$cle] ?? $defaut;
    }

    /** @return array<string, mixed> */
    public function toutQuery(): array
    {
        return $this->query;
    }

    public function post(string $cle, mixed $defaut = null): mixed
    {
        return $this->post[$cle] ?? $defaut;
    }

    /** @return array<string, mixed> */
    public function toutPost(): array
    {
        return $this->post;
    }

    public function entete(string $nom, ?string $defaut = null): ?string
    {
        return $this->entetes[strtolower($nom)] ?? $defaut;
    }

    /** @return array<string, string> tous les en-têtes, noms en minuscules */
    public function entetes(): array
    {
        return $this->entetes;
    }

    public function cookie(string $nom, ?string $defaut = null): ?string
    {
        $valeur = $this->cookies[$nom] ?? null;

        return null === $valeur ? $defaut : (string) $valeur;
    }

    /** @return array<string, mixed> */
    public function fichiers(): array
    {
        return $this->fichiers;
    }

    public function serveur(string $cle, mixed $defaut = null): mixed
    {
        return $this->serveur[$cle] ?? $defaut;
    }

    public function corps(): string
    {
        return $this->corps;
    }

    public function estHtmx(): bool
    {
        return 'true' === $this->entete('hx-request');
    }

    public function attendJson(): bool
    {
        return str_contains($this->entete('accept', ''), 'application/json')
            || str_starts_with($this->chemin, '/api/');
    }

    /** Origine (schéma + hôte) déduite de la requête, ex. https://portail.example.org ; vide si l'hôte est invalide. */
    public function origine(): string
    {
        $hote = (string) $this->entete('host', (string) $this->serveur('SERVER_NAME', ''));
        if (1 !== preg_match('/^[a-zA-Z0-9.-]+(:\d{1,5})?$/', $hote)) {
            return '';
        }

        return ($this->estSecurisee() ? 'https' : 'http').'://'.strtolower($hote);
    }

    public function estSecurisee(): bool
    {
        $https = $this->serveur('HTTPS');
        if (\is_string($https) && '' !== $https && 'off' !== strtolower($https)) {
            return true;
        }

        return 'https' === strtolower($this->entete('x-forwarded-proto', ''));
    }

    /** Attributs posés par le routeur et les middlewares (paramètres de route, utilisateur…). */
    public function avecAttribut(string $cle, mixed $valeur): self
    {
        $clone = clone $this;
        $clone->attributs[$cle] = $valeur;

        return $clone;
    }

    public function attribut(string $cle, mixed $defaut = null): mixed
    {
        return $this->attributs[$cle] ?? $defaut;
    }

    /** @return array<string, string> */
    public function parametresRoute(): array
    {
        /** @var array<string, string> $parametres */
        $parametres = $this->attributs['_route_params'] ?? [];

        return $parametres;
    }
}
