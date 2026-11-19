<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Support;

use PortailAsso\Core\Kernel\Config;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Module\ModuleInterface;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;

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

    /** @param list<ModuleInterface> $modules */
    public function __construct(
        private readonly string $racine,
        private readonly array $modules = [],
        public string $ip = '192.0.2.10',
    ) {
    }

    public function kernel(): Kernel
    {
        return new Kernel($this->racine, Config::charger($this->racine.'/var', []), new ModuleRegistry($this->modules));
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
     */
    private function envoyer(string $methode, string $uri, array $donnees, array $entetes = []): Response
    {
        $requete = Request::creer($methode, $uri, $donnees, $entetes + ['Host' => 'portail.test'], $this->cookies, ['REMOTE_ADDR' => $this->ip]);
        $reponse = $this->kernel()->handle($requete);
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
