<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel;

use PortailAsso\Core\Http\Controller\AccueilController;
use PortailAsso\Core\Http\Controller\InstallationController;
use PortailAsso\Core\Http\Controller\SanteController;
use PortailAsso\Core\Infrastructure\Logger\FichierLogger;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\Migrateur;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\MaintenanceMiddleware;
use PortailAsso\Core\Kernel\Http\Pipeline;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Http\SecurityHeadersMiddleware;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use Psr\Log\LoggerInterface;

/**
 * Cœur de l'application : assemble la configuration, le conteneur, les modules,
 * les routes et le pipeline de middlewares, puis traite une requête.
 */
final class Kernel
{
    public const VERSION = '0.1.0-dev';

    private readonly Container $conteneur;

    private bool $demarre = false;

    /** @var array<string, string> modules demandés mais refusés : id => raison */
    private array $modulesRefuses = [];

    public function __construct(
        private readonly string $racine,
        private readonly Config $config,
        private readonly ?ModuleRegistry $registreFourni = null,
        private readonly string $idRequete = '',
    ) {
        $this->conteneur = new Container();
    }

    /** @param array<string, string>|null $env */
    public static function depuisRacine(string $racine, ?array $env = null): self
    {
        $racine = rtrim($racine, '/');

        return new self($racine, Config::charger($racine.'/var', $env), null, self::genererIdRequete());
    }

    public static function genererIdRequete(): string
    {
        return bin2hex(random_bytes(6));
    }

    public function racine(): string
    {
        return $this->racine;
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function conteneur(): Container
    {
        $this->demarrer();

        return $this->conteneur;
    }

    public function routes(): RouteCollection
    {
        return $this->conteneur()->get(RouteCollection::class);
    }

    public function modules(): ModuleRegistry
    {
        return $this->conteneur()->get(ModuleRegistry::class);
    }

    /** @return array<string, string> */
    public function modulesRefuses(): array
    {
        $this->demarrer();

        return $this->modulesRefuses;
    }

    /**
     * Construit les services, active les modules et enregistre les routes. Idempotent.
     */
    public function demarrer(): void
    {
        if ($this->demarre) {
            return;
        }
        $this->demarre = true;

        $c = $this->conteneur;
        $config = $this->config;
        $racine = $this->racine;
        $env = $config->environnement();

        date_default_timezone_set($config->chaine('app.fuseau', 'Europe/Paris'));

        $c->instance(self::class, $this);
        $c->instance(Config::class, $config);
        $c->instance(Environnement::class, $env);

        $logger = new FichierLogger(
            $racine.'/var/logs',
            $config->secrets(),
            Environnement::Production === $env ? 'info' : 'debug',
            '' === $this->idRequete ? '-' : $this->idRequete,
        );
        $c->instance(FichierLogger::class, $logger);
        $c->instance(LoggerInterface::class, $logger);

        $c->definir(Traducteur::class, static fn (): Traducteur => new Traducteur($racine.'/translations', $config->chaine('app.langue', 'fr')));
        $c->definir(RouteCollection::class, static fn (): RouteCollection => new RouteCollection());
        $c->definir(Connexion::class, static fn (): Connexion => Connexion::depuisConfig($config));
        $c->definir(Vues::class, static function (Container $c) use ($racine, $env): Vues {
            $cache = $racine.'/var/cache/twig';
            if (!is_dir($cache) && !@mkdir($cache, 0o750, true)) {
                $cache = null;
            }

            return new Vues($racine.'/templates', Environnement::Test === $env ? null : $cache, $env, $c->get(Traducteur::class), $c->get(RouteCollection::class), self::VERSION);
        });

        // Modules : découverte, activation selon la base (ou la configuration), services et routes.
        $registre = $this->registreFourni ?? ModuleRegistry::decouvrir($racine.'/src/Modules');
        $this->modulesRefuses = $registre->activer($this->modulesDemandes($c), self::VERSION);
        foreach ($this->modulesRefuses as $id => $raison) {
            $logger->warning('Module "{module}" non activé : {raison}', ['module' => $id, 'raison' => $raison]);
        }
        $c->instance(ModuleRegistry::class, $registre);
        $c->definir(Migrateur::class, static fn (Container $c): Migrateur => new Migrateur(
            $c->get(Connexion::class),
            ['core' => $racine.'/migrations/core'] + $registre->dossiersMigrations(),
            $c->get(LoggerInterface::class),
        ));
        $registre->enregistrerServices($c);

        $routes = $c->get(RouteCollection::class);
        if ($config->estInstallee()) {
            $this->routesNoyau($routes);
            $registre->enregistrerRoutes($routes);
        } else {
            // Routes de l'assistant : elles n'existent pas une fois le portail installé (ACCEPTANCE_TESTS 2.7).
            $routes->groupe('', static function (RouteCollection $r): void {
                $r->get('/install', [InstallationController::class, 'afficher'], ['nom' => 'core.installation']);
                $r->post('/install', [InstallationController::class, 'traiter'], ['nom' => 'core.installation.traiter']);
            }, [], 'core');
        }
    }

    /**
     * Modules à activer : `parametres.modules_actifs` si la table existe, sinon
     * la liste par défaut de la configuration (installation, tests).
     *
     * @return list<string>
     */
    private function modulesDemandes(Container $c): array
    {
        $defaut = $this->config->modulesParDefaut();
        if (!$this->config->estInstallee() || '' === $this->config->chaine('db.dsn')) {
            return $defaut;
        }
        try {
            $connexion = $c->get(Connexion::class);
            if (!$connexion->tableExiste('parametres')) {
                return $defaut;
            }
            $requete = $connexion->pdo()->prepare('SELECT valeur FROM parametres WHERE cle = :cle');
            $requete->execute(['cle' => 'modules.actifs']);
            $valeur = $requete->fetchColumn();
            if (!\is_string($valeur)) {
                return $defaut;
            }
            $liste = json_decode($valeur, true);

            return \is_array($liste) ? array_values(array_map('strval', $liste)) : $defaut;
        } catch (\PDOException $e) {
            $c->get(LoggerInterface::class)->error('Base de données injoignable au démarrage : {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return $defaut;
        }
    }

    private function routesNoyau(RouteCollection $routes): void
    {
        $routes->groupe('', static function (RouteCollection $r): void {
            $r->get('/', [AccueilController::class, 'index'], ['nom' => 'core.accueil']);
            $r->get('/sante', [SanteController::class, 'index'], ['nom' => 'core.sante']);
        }, [], 'core');
    }

    public function handle(Request $requete): Response
    {
        try {
            $this->demarrer();
        } catch (\Throwable $e) {
            return $this->reponseErreur($requete, $e);
        }

        $pipeline = (new Pipeline())
            ->ajouter(new SecurityHeadersMiddleware('https' === parse_url($this->config->chaine('app.url'), PHP_URL_SCHEME)));
        if ($this->config->estInstallee() && '' !== $this->config->chaine('db.dsn')) {
            $pipeline->ajouter(new MaintenanceMiddleware(
                $this->conteneur->get(Migrateur::class),
                $this->conteneur->get(Vues::class),
                $this->conteneur->get(LoggerInterface::class),
            ));
        }

        try {
            // Les erreurs sont converties en réponse à l'intérieur du pipeline :
            // les pages d'erreur reçoivent ainsi les en-têtes de sécurité.
            return $pipeline->executer($requete, function (Request $r): Response {
                try {
                    return $this->dispatcher($r);
                } catch (\Throwable $e) {
                    return $this->reponseErreur($r, $e);
                }
            });
        } catch (\Throwable $e) {
            return $this->reponseErreur($requete, $e);
        }
    }

    private function dispatcher(Request $requete): Response
    {
        if (!$this->config->estInstallee() && !str_starts_with($requete->chemin(), '/install')) {
            return $this->versInstallation($requete);
        }

        [$route, $parametres] = $this->routes()->resoudre($requete->methode(), $requete->chemin());
        $requete = $requete->avecAttribut('_route', $route)->avecAttribut('_route_params', $parametres);

        $pipeline = new Pipeline();
        foreach ($route->middlewares() as $middleware) {
            $pipeline->ajouter(\is_string($middleware) ? $this->conteneur->get($middleware) : $middleware);
        }

        return $pipeline->executer($requete, function (Request $r) use ($route): Response {
            $gestionnaire = $route->gestionnaire();
            if ($gestionnaire instanceof \Closure) {
                $reponse = $gestionnaire($r, ...array_values($r->parametresRoute()));
            } else {
                [$classe, $methode] = $gestionnaire;
                $reponse = $this->conteneur->get($classe)->{$methode}($r, ...array_values($r->parametresRoute()));
            }
            if (!$reponse instanceof Response) {
                throw new \LogicException(sprintf('Le gestionnaire de la route "%s" doit retourner une Response.', $route->motif()));
            }

            return $reponse;
        });
    }

    /** Portail non installé : toute page mène à l'assistant (ACCEPTANCE_TESTS 2.1). */
    private function versInstallation(Request $requete): Response
    {
        if ($requete->attendJson()) {
            return Response::json(['erreur' => ['code' => 'non_installe', 'message' => 'Portail non installé.']], 503);
        }

        return Response::redirection('/install', 302)->avecEntete('Cache-Control', 'no-store');
    }

    private function reponseErreur(Request $requete, \Throwable $e): Response
    {
        $statut = $e instanceof HttpException ? $e->statut() : 500;
        $entetes = $e instanceof HttpException ? $e->entetes() : [];
        $env = $this->config->environnement();

        if ($statut >= 500) {
            $this->logger()->error('Erreur {statut} sur {methode} {chemin} : {message}', [
                'statut' => $statut,
                'methode' => $requete->methode(),
                'chemin' => $requete->chemin(),
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);
        }

        $detail = $env->afficheTraces() ? [
            'classe' => $e::class,
            'message' => $e->getMessage(),
            'fichier' => $e->getFile().':'.$e->getLine(),
            'trace' => $e->getTraceAsString(),
        ] : null;

        if ($requete->attendJson()) {
            $corps = ['erreur' => ['code' => (string) $statut, 'message' => $this->messageErreur($statut)]];
            if (null !== $detail) {
                $corps['erreur']['detail'] = $detail;
            }
            $reponse = Response::json($corps, $statut);
        } else {
            try {
                $vues = $this->conteneur->get(Vues::class);
                $reponse = $vues->reponse('erreur/generique.html.twig', [
                    'statut' => $statut,
                    'titre' => $this->messageErreur($statut),
                    'texte' => $this->messageErreur($statut, 'texte'),
                    'detail' => $detail,
                    'id_requete' => $this->idRequete,
                ], $requete, $statut);
            } catch (\Throwable $erreurRendu) {
                $this->logger()->critical('Impossible de rendre la page d\'erreur : {message}', ['message' => $erreurRendu->getMessage(), 'exception' => $erreurRendu]);
                $reponse = Response::texte(sprintf("Erreur %d\n", $statut), $statut);
            }
        }
        foreach ($entetes as $nom => $valeur) {
            $reponse->avecEntete($nom, $valeur);
        }

        return $reponse;
    }

    private function messageErreur(int $statut, string $partie = 'titre'): string
    {
        $traducteur = $this->conteneur->get(Traducteur::class);
        $cle = 'core.erreur.'.$statut.'.'.$partie;

        return $traducteur->existe($cle) ? $traducteur->t($cle) : $traducteur->t('core.erreur.generique.'.$partie);
    }

    private function logger(): LoggerInterface
    {
        if ($this->conteneur->a(LoggerInterface::class)) {
            return $this->conteneur->get(LoggerInterface::class);
        }

        return new FichierLogger($this->racine.'/var/logs', $this->config->secrets());
    }
}
