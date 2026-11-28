<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel;

/**
 * Chaînes d'interface externalisées : translations/<langue>/<composant>.php
 * retourne un tableau imbriqué ; la clé "core.accueil.titre" lit
 * translations/fr/core.php → ['accueil' => ['titre' => '…']].
 */
final class Traducteur
{
    /** @var array<string, array<string, mixed>> composant => tableau */
    private array $catalogues = [];

    /**
     * @param array<string, string> $dossiersComposants composant => dossier de traductions propre
     *                                                  (modules tiers : extensions/<id>/translations)
     */
    public function __construct(
        private readonly string $dossier,
        private readonly string $langue = 'fr',
        private readonly array $dossiersComposants = [],
    ) {
    }

    public function langue(): string
    {
        return $this->langue;
    }

    /**
     * @param array<string, scalar> $parametres remplacements {nom}
     */
    public function t(string $cle, array $parametres = []): string
    {
        $valeur = $this->chercher($cle);
        if (null === $valeur) {
            return $cle;
        }
        if ([] !== $parametres) {
            $remplacements = [];
            foreach ($parametres as $nom => $param) {
                $remplacements['{'.$nom.'}'] = (string) $param;
            }
            $valeur = strtr($valeur, $remplacements);
        }

        return $valeur;
    }

    public function existe(string $cle): bool
    {
        return null !== $this->chercher($cle);
    }

    private function chercher(string $cle): ?string
    {
        $segments = explode('.', $cle);
        if (\count($segments) < 2) {
            return null;
        }
        $composant = array_shift($segments);
        $catalogue = $this->catalogue($composant);
        $valeur = $catalogue;
        foreach ($segments as $segment) {
            if (!\is_array($valeur) || !\array_key_exists($segment, $valeur)) {
                return null;
            }
            $valeur = $valeur[$segment];
        }

        return \is_string($valeur) ? $valeur : null;
    }

    /** @return array<string, mixed> */
    private function catalogue(string $composant): array
    {
        if (!isset($this->catalogues[$composant])) {
            $fichier = sprintf('%s/%s/%s.php', rtrim($this->dossiersComposants[$composant] ?? $this->dossier, '/'), $this->langue, $composant);
            $this->catalogues[$composant] = [];
            if (is_file($fichier)) {
                $lu = require $fichier;
                if (\is_array($lu)) {
                    /** @var array<string, mixed> $lu */
                    $this->catalogues[$composant] = $lu;
                }
            }
        }

        return $this->catalogues[$composant];
    }
}
