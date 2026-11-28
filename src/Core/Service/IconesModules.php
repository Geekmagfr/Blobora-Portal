<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Infrastructure\Fichiers\AssainisseurSvg;
use PortailAsso\Core\Kernel\Module\ManifesteInvalide;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;

/**
 * Icône unique de chaque module (et du noyau), lue dans son manifeste, assainie,
 * puis insérée telle quelle dans la page : `icone_module('stock')` remplace les
 * émojis recopiés dans l'espace, le menu, les actions rapides et l'aide
 * (docs/specifications/modules.md §3.3).
 */
final class IconesModules
{
    /** @var array<string, ?string> SVG assaini par composant (null : pas d'icône) */
    private array $svg = [];

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly string $racine,
        private readonly AssainisseurSvg $assainisseur = new AssainisseurSvg(),
    ) {
    }

    /**
     * Balise <svg> prête à insérer (décorative : aria-hidden), ou chaîne vide si le
     * composant n'a pas d'icône. La taille est en pixels CSS.
     */
    public function balise(string $id, int $taille = 20, string $classe = ''): string
    {
        $svg = $this->svg($id);
        if (null === $svg) {
            return '';
        }
        $classes = trim('icone-module '.$classe);
        $attributs = sprintf('class="%s" width="%d" height="%d" aria-hidden="true" focusable="false"',
            htmlspecialchars($classes, ENT_QUOTES), $taille, $taille);

        return (string) preg_replace('/^<svg\b/', '<svg '.$attributs, $svg, 1);
    }

    public function existe(string $id): bool
    {
        return null !== $this->svg($id);
    }

    private function svg(string $id): ?string
    {
        if (\array_key_exists($id, $this->svg)) {
            return $this->svg[$id];
        }
        $chemin = $this->chemin($id);
        $contenu = null !== $chemin && is_file($chemin) ? file_get_contents($chemin) : false;

        return $this->svg[$id] = false === $contenu ? null : $this->assainisseur->assainir($contenu);
    }

    private function chemin(string $id): ?string
    {
        if ('core' === $id) {
            return $this->racine.'/src/Core/icone.svg';
        }
        $modules = $this->modules->disponibles();
        if (!isset($modules[$id])) {
            // Module tiers non accepté : l'icône vient de son manifeste (fichier SVG assaini, aucun code exécuté).
            $tiers = $this->modules->tiersNonCharges()[$id] ?? null;

            return null === $tiers ? null : $tiers['manifeste']->cheminIcone();
        }
        try {
            return $modules[$id]->manifeste()?->cheminIcone();
        } catch (ManifesteInvalide) {
            return null;
        }
    }
}
