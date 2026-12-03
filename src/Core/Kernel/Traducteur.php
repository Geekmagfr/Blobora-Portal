<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel;

/**
 * Chaînes d'interface externalisées : translations/<langue>/<composant>.php
 * retourne un tableau imbriqué ; la clé "core.accueil.titre" lit
 * translations/fr/core.php → ['accueil' => ['titre' => '…']].
 */
final class Traducteur
{
    /** @var array<string, array<string, mixed>> composant => tableau */
    private array $catalogues = [];

    /** @var (\Closure(): Vocabulaire)|null vocabulaire en vigueur, lu au premier jeton rencontré */
    private ?\Closure $sourceVocabulaire = null;

    private ?Vocabulaire $vocabulaire = null;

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

    /**
     * Dossiers de traductions des modules officiels (src/Modules/<Nom>/translations, ADR 0041),
     * pour les outils qui lisent le dépôt sans démarrer le noyau (vérifications, tests).
     *
     * @return array<string, string> composant => dossier
     */
    public static function dossiersModules(string $dossierModules): array
    {
        $dossiers = [];
        foreach (glob(rtrim($dossierModules, '/').'/*/translations', \GLOB_ONLYDIR) ?: [] as $dossier) {
            $dossiers[strtolower(basename(\dirname($dossier)))] = $dossier;
        }

        return $dossiers;
    }

    /** @param \Closure(): Vocabulaire $source */
    public function definirVocabulaire(\Closure $source): void
    {
        $this->sourceVocabulaire = $source;
        $this->vocabulaire = null;
    }

    public function vocabulaire(): Vocabulaire
    {
        if (null === $this->vocabulaire) {
            $this->vocabulaire = null === $this->sourceVocabulaire ? Vocabulaire::parDefaut() : ($this->sourceVocabulaire)();
        }

        return $this->vocabulaire;
    }

    /** Remplace les jetons de vocabulaire ([[contributeur]]…) d'un texte déjà traduit. */
    public function adapter(string $texte): string
    {
        return str_contains($texte, '[[') ? $this->vocabulaire()->appliquer($texte) : $texte;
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

        return $this->adapter($valeur);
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
