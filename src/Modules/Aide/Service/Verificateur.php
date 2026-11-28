<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Aide\Service;

use PortailAsso\Core\Kernel\Http\RouteCollection;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Modules\Aide\Domain\Catalogue;

/**
 * Contrôles de `bin/console aide:verifier` (modules/aide/SPECIFICATION.md §8.1).
 *
 * Erreurs (code de sortie 1) : fichier invalide, clé en double, lien « aide:… »
 * ou « voir_aussi » vers une clé inconnue, module requis inconnu, route citée
 * qui n'existe pas. Avertissements : écrans sans article dédié — l'aide du
 * composant s'affiche alors à leur place.
 */
final class Verificateur
{
    /** Pages qui ne sont pas des écrans : fichiers, images, exports, étiquettes à imprimer. */
    private const NON_ECRANS = '/\.(export|csv|miniature|photo|image|etiquettes?|donnees|icone|manifeste|service_worker|changelog)(\.|$)|\.api\.|^core\.(pwa|identite|media|cron|sante)/';

    public function __construct(
        private readonly CatalogueAide $catalogue,
        private readonly ModuleRegistry $modules,
        private readonly RouteCollection $routes,
    ) {
    }

    /** @return array{erreurs: list<string>, avertissements: list<string>, articles: int} */
    public function verifier(): array
    {
        $catalogue = $this->catalogue->compiler();
        $erreurs = $catalogue->erreurs;
        $connus = ['core', ...array_keys($this->modules->disponibles())];
        $actifs = ['core', ...$this->modules->idsActifs()];
        $noms = array_values(array_filter(array_map(static fn ($r): ?string => $r->nom(), $this->routes->toutes())));

        foreach ($catalogue->articles as $article) {
            foreach ([...$article->voirAussi, ...$article->liens] as $cle) {
                if (null === $catalogue->article($cle)) {
                    $erreurs[] = sprintf('%s : lien vers « %s », article inconnu', $article->fichier, $cle);
                }
            }
            foreach ($article->requiert as $module) {
                if (!\in_array($module, $connus, true)) {
                    $erreurs[] = sprintf('%s : requiert « %s », module inconnu', $article->fichier, $module);
                }
            }
            foreach ($article->segments as $segment) {
                foreach ($segment['modules'] as $module) {
                    if (!\in_array($module, $connus, true)) {
                        $erreurs[] = sprintf('%s : « ::: si-module %s », module inconnu', $article->fichier, $module);
                    }
                }
            }
            // Les routes d'un module ne sont enregistrées que s'il est actif.
            if (!\in_array($article->composant, $actifs, true) || [] !== array_diff($article->requiert, $actifs)) {
                continue;
            }
            foreach ($article->routes as $motif) {
                $prefixe = str_ends_with($motif, '*') ? substr($motif, 0, -1) : null;
                $trouve = array_filter($noms, static fn (string $nom): bool => null === $prefixe ? $nom === $motif : str_starts_with($nom, $prefixe));
                if ([] === $trouve) {
                    $erreurs[] = sprintf('%s : route « %s » introuvable', $article->fichier, $motif);
                }
            }
        }

        return ['erreurs' => $erreurs, 'avertissements' => $this->ecransSansArticle($catalogue, $actifs), 'articles' => \count($catalogue->articles)];
    }

    /**
     * @param list<string> $actifs
     *
     * @return list<string>
     */
    private function ecransSansArticle(Catalogue $catalogue, array $actifs): array
    {
        $avertissements = [];
        foreach ($this->routes->toutes() as $route) {
            $nom = $route->nom();
            if (null === $nom || $route->estPublique() || !\in_array('GET', $route->methodes(), true) || 1 === preg_match(self::NON_ECRANS, $nom)) {
                continue;
            }
            $couverte = false;
            foreach ($catalogue->articles as $article) {
                if (!$article->brouillon && $article->correspondance($nom) > 0) {
                    $couverte = true;
                    break;
                }
            }
            if (!$couverte && \in_array($route->composant(), $actifs, true)) {
                $avertissements[] = sprintf('écran %s (%s) : pas d\'article dédié, l\'aide du composant s\'affiche', $nom, $route->motif());
            }
        }

        return $avertissements;
    }
}
