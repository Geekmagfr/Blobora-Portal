<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Securite;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Kernel\Http\Route;
use Blobora\Modules\Adherents\Module as ModuleAdherents;
use Blobora\Modules\Caisse\Module as ModuleCaisse;
use Blobora\Modules\Stock\Module as ModuleStock;
use Blobora\Modules\Wiki\Module as ModuleWiki;
use Blobora\Tests\Fixtures\ModuleTest\Module as ModuleEssai;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

/**
 * ACCEPTANCE_TESTS 3.7 — test transversal « matrice » : toutes les routes du
 * noyau et des modules actifs, pour un anonyme et pour chaque rôle.
 */
final class MatriceAccesTest extends PortailInstalle
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec("UPDATE parametres SET valeur = '[\"essai\", \"stock\"]' WHERE cle = 'modules.actifs'");
    }

    protected function modulesInstalles(): array
    {
        return [new ModuleStock(), new ModuleCaisse(), new ModuleAdherents(), new ModuleWiki()];
    }

    /** @return list<Route> */
    private function routes(): array
    {
        $routes = $this->navigateur([new ModuleEssai(), new ModuleStock(), new ModuleCaisse(), new ModuleAdherents(), new ModuleWiki()])->kernel()->routes()->toutes();
        self::assertNotEmpty($routes);

        return $routes;
    }

    /** Valeurs plausibles, essayées dans l'ordre jusqu'à ce que l'adresse fabriquée corresponde à sa route. */
    private const EXEMPLES = [
        'uuid' => ['00000000-0000-4000-8000-000000000000'],
        'jeton' => ['0000000000000000000000000000000000000000000000000000000000000000'],
        'code' => ['X1', 'core.qualite_tiers', 'VELO-000001', 'ART-000001', 'ENS-000001'],
        'objet' => ['VELO-000001', '1'],
        'piece' => ['1'],
        'numero' => ['ENC-2026-0001', 'REM-2026-0001'],
        'ecriture' => ['ENC-2026-0001'],
        'famille' => ['velo'],
        'action' => ['commencer'],
        'type' => ['utilisateur', 'entree', 'stock.objet'],
        'cible' => ['stock.objet'],
        'id' => ['1', 'stock'],
    ];

    private static function chemin(Route $route): string
    {
        // Première combinaison d'exemples (produit cartésien) que la route accepte.
        $combinaisons = [[]];
        foreach (self::parametres($route) as $nom) {
            $suivantes = [];
            foreach ($combinaisons as $combinaison) {
                foreach (self::EXEMPLES[$nom] ?? ['1'] as $exemple) {
                    $suivantes[] = $combinaison + [$nom => $exemple];
                }
            }
            $combinaisons = $suivantes;
        }
        $chemin = $route->generer($combinaisons[0]);
        foreach ($combinaisons as $valeurs) {
            if (null !== $route->correspond($route->generer($valeurs))) {
                $chemin = $route->generer($valeurs);
                break;
            }
        }
        self::assertNotNull($route->correspond($chemin), 'adresse d\'exemple invalide pour '.$route->motif());

        return $chemin;
    }

    /** @return list<string> */
    private static function parametres(Route $route): array
    {
        preg_match_all('/\{([a-zA-Z_]+)/', $route->motif(), $m);

        return $m[1];
    }

    private static function methode(Route $route): string
    {
        return $route->methodes()[0];
    }

    private function appeler(Navigateur $nav, Route $route): int
    {
        return 'GET' === self::methode($route)
            ? $nav->get(self::chemin($route))->statut()
            : $nav->post(self::chemin($route), [], true, '/connexion')->statut();
    }

    public function testToutesLesRoutesDEcritureNonPubliquesOntUnePermission(): void
    {
        $sansPermission = [];
        foreach ($this->routes() as $route) {
            if ($route->estEcriture() && !$route->estPublique() && null === $route->permission()) {
                $sansPermission[] = self::methode($route).' '.$route->motif();
            }
        }

        self::assertSame([], $sansPermission, 'chaque route d\'écriture doit déclarer sa permission');
    }

    public function testToutesLesPermissionsDeRouteExistent(): void
    {
        $policy = $this->navigateur([new ModuleEssai(), new ModuleStock(), new ModuleCaisse(), new ModuleAdherents(), new ModuleWiki()])->kernel()->conteneur()->get(Policy::class);
        foreach ($this->routes() as $route) {
            if (null !== $route->permission()) {
                self::assertTrue($policy->existe($route->permission()), $route->permission());
            }
        }
    }

    public function testUnAnonymeNAccedeQuAuxRoutesPubliques(): void
    {
        foreach ($this->routes() as $route) {
            if ($route->estPublique()) {
                continue;
            }
            $nav = $this->navigateur([new ModuleEssai(), new ModuleStock(), new ModuleCaisse(), new ModuleAdherents(), new ModuleWiki()]);
            $statut = $this->appeler($nav, $route);
            $attendu = 'GET' === self::methode($route) ? 302 : 401;
            self::assertSame($attendu, $statut, self::methode($route).' '.$route->motif());
            if (302 === $statut) {
                self::assertStringStartsWith('/connexion', (string) $nav->derniere?->entete('Location'));
            }
        }
    }

    public function testChaqueRoleObtientExactementCeQueLaMatriceAutorise(): void
    {
        $policy = $this->navigateur([new ModuleEssai(), new ModuleStock(), new ModuleCaisse(), new ModuleAdherents(), new ModuleWiki()])->kernel()->conteneur()->get(Policy::class);
        foreach (Role::cases() as $role) {
            $identifiant = 'compte-'.$role->value;
            $this->creerCompte($identifiant, $role);
            foreach ($this->routes() as $route) {
                if ($route->estPublique() || \in_array($route->nom(), ['core.deconnexion'], true)) {
                    continue;
                }
                $nav = $this->navigateur([new ModuleEssai(), new ModuleStock(), new ModuleCaisse(), new ModuleAdherents(), new ModuleWiki()]);
                $nav->connecter($identifiant, self::MOT_DE_PASSE);
                $nav->get('/');
                $statut = $this->appeler($nav, $route);
                $autorise = null === $route->permission() || $policy->roleAutorise($role, $route->permission());
                $libelle = sprintf('%s : %s %s (%s)', $role->value, self::methode($route), $route->motif(), $route->permission() ?? 'connecté');
                if ($autorise) {
                    self::assertNotSame(403, $statut, $libelle.' devrait être autorisé');
                    self::assertNotSame(401, $statut, $libelle);
                } else {
                    self::assertSame(403, $statut, $libelle.' devrait être refusé');
                }
            }
        }
    }

    public function testUnLecteurNeModifieRienEnDehorsDeSonCompte(): void
    {
        $this->creerCompte('lecteur', Role::Lecteur);
        $policy = $this->navigateur([new ModuleEssai(), new ModuleStock(), new ModuleCaisse(), new ModuleAdherents(), new ModuleWiki()])->kernel()->conteneur()->get(Policy::class);

        self::assertSame(['core.compte.personnel', 'essai.voir', 'stock.objet.consulter', 'stock.intervention.consulter', 'stock.article.consulter', 'stock.regroupement.consulter'], $policy->permissionsDuRole(Role::Lecteur), 'aucune permission d\'écriture');
        foreach ($this->routes() as $route) {
            if (!$route->estEcriture() || $route->estPublique() || \in_array($route->permission(), $policy->permissionsDuRole(Role::Lecteur), true)) {
                continue;
            }
            $nav = $this->navigateur([new ModuleEssai(), new ModuleStock(), new ModuleCaisse(), new ModuleAdherents(), new ModuleWiki()]);
            $nav->connecter('lecteur', self::MOT_DE_PASSE);
            $nav->get('/');
            self::assertSame(403, $this->appeler($nav, $route), $route->motif());
        }
    }
}
