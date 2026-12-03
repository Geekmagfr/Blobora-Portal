<?php

declare(strict_types=1);

namespace Blobora\Tests\Support;

use Blobora\Core\Kernel\Config;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleInterface;
use Blobora\Core\Kernel\Module\ModuleRegistry;

/**
 * Navigateur de test : un nouveau noyau par requête (comme en production),
 * cookies conservés et jeton anti-CSRF relu dans la dernière page HTML.
 */
final class Navigateur
{
    /** @var array<string, string> */
    public array $cookies = [];

    public ?Response $derniere = null;

    private string $jeton = '';

    /**
     * @param list<ModuleInterface> $modules
     * @param array<string, string> $env variables d'environnement supplémentaires (ex. autre compte SQL)
     */
    public function __construct(
        private readonly string $racine,
        private readonly array $modules = [],
        public string $ip = '192.0.2.10',
        private readonly array $env = [],
    ) {
    }

    public function kernel(): Kernel
    {
        return new Kernel($this->racine, Config::charger($this->racine.'/var', $this->env + ['PORTAIL_APP_ENV' => 'test']), new ModuleRegistry($this->modules));
    }

    /** @param array<string, string> $entetes */
    public function get(string $uri, array $entetes = []): Response
    {
        return $this->envoyer('GET', $uri, [], $entetes);
    }

    /**
     * Soumission de formulaire ; le jeton anti-CSRF est ajouté automatiquement
     * (relu au besoin sur $pageDuFormulaire), sauf si $avecJeton vaut false.
     *
     * @param array<string, mixed> $donnees
     */
    public function post(string $uri, array $donnees = [], bool $avecJeton = true, string $pageDuFormulaire = '/connexion'): Response
    {
        if ($avecJeton) {
            if ('' === $this->jeton) {
                $this->get($pageDuFormulaire);
            }
            $donnees += ['_csrf' => $this->jeton];
        }

        return $this->envoyer('POST', $uri, $donnees);
    }

    /**
     * Requête POST sans jeton de formulaire, avec des en-têtes (appels faits par un script de la page).
     *
     * @param array<string, mixed> $donnees
     * @param array<string, string> $entetes
     */
    public function postScript(string $uri, array $donnees, array $entetes): Response
    {
        return $this->envoyer('POST', $uri, $donnees, $entetes);
    }

    /** Pose un cookie comme le ferait le navigateur. */
    public function poserCookie(string $nom, string $valeur): void
    {
        $this->cookies[$nom] = $valeur;
    }

    /**
     * Formulaire avec fichiers : chaque entrée de $fichiers est le chemin d'un
     * fichier local, transmis comme une entrée de $_FILES.
     *
     * @param array<string, mixed> $donnees
     * @param array<string, string> $fichiers
     */
    public function televerser(string $uri, array $donnees, array $fichiers, string $pageDuFormulaire): Response
    {
        if ('' === $this->jeton) {
            $this->get($pageDuFormulaire);
        }
        $donnees += ['_csrf' => $this->jeton];
        $entrees = [];
        foreach ($fichiers as $champ => $chemin) {
            $entrees[$champ] = ['name' => basename($chemin), 'type' => 'application/octet-stream', 'tmp_name' => $chemin, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($chemin)];
        }

        return $this->envoyer('POST', $uri, $donnees, [], $entrees);
    }

    /**
     * Champ de fichier multiple (`photos[]`) : $_FILES « par attribut », comme PHP le construit.
     *
     * @param array<string, mixed> $donnees
     * @param list<string> $chemins
     */
    public function televerserPlusieurs(string $uri, array $donnees, string $champ, array $chemins, string $pageDuFormulaire): Response
    {
        if ('' === $this->jeton) {
            $this->get($pageDuFormulaire);
        }
        $donnees += ['_csrf' => $this->jeton];
        $entree = ['name' => [], 'type' => [], 'tmp_name' => [], 'error' => [], 'size' => []];
        foreach ($chemins as $chemin) {
            $entree['name'][] = basename($chemin);
            $entree['type'][] = 'application/octet-stream';
            $entree['tmp_name'][] = $chemin;
            $entree['error'][] = UPLOAD_ERR_OK;
            $entree['size'][] = (int) filesize($chemin);
        }

        return $this->envoyer('POST', $uri, $donnees, [], [$champ => $entree]);
    }

    public function connecter(string $identifiant, string $motDePasse): Response
    {
        $this->jeton = '';
        $this->get('/connexion');

        return $this->post('/connexion', ['identifiant' => $identifiant, 'mot_de_passe' => $motDePasse]);
    }

    public function jeton(): string
    {
        return $this->jeton;
    }

    public function oublierJeton(): void
    {
        $this->jeton = '';
    }

    /**
     * @param array<string, mixed> $donnees
     * @param array<string, string> $entetes
     * @param array<string, mixed> $fichiers
     */
    private function envoyer(string $methode, string $uri, array $donnees, array $entetes = [], array $fichiers = []): Response
    {
        $requete = Request::creer($methode, $uri, $donnees, $entetes + ['Host' => 'portail.test'], $this->cookies, ['REMOTE_ADDR' => $this->ip], $fichiers);
        $kernel = $this->kernel();
        $reponse = $kernel->handle($requete);
        $kernel->terminer();
        foreach ($reponse->cookies() as $cookie) {
            [$paire] = explode(';', $cookie, 2);
            [$nom, $valeur] = explode('=', $paire, 2);
            if (str_contains($cookie, 'Max-Age=0') || 1 === preg_match('/Max-Age=-/', $cookie) || '' === $valeur) {
                unset($this->cookies[$nom]);
            } else {
                $this->cookies[$nom] = rawurldecode($valeur);
            }
        }
        if (1 === preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $reponse->corps(), $m)) {
            $this->jeton = $m[1];
        }
        $this->derniere = $reponse;

        return $reponse;
    }
}
