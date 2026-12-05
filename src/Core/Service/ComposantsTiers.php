<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Kernel\Module\LecteurManifeste;
use Blobora\Core\Kernel\Module\ManifesteInvalide;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Core\Kernel\Module\ModuleRegistry;

/**
 * Logiciels libres sur lesquels le portail s'appuie, crédités dans « À propos » :
 * - les bibliothèques PHP installées par Composer, lues dans `vendor/composer/installed.json`
 *   (hors outils de développement) : rien à déclarer à la main, aucun oubli possible ;
 * - les autres composants (scripts, outils du système, bibliothèques C), déclarés dans le champ
 *   `composants` de `noyau.json` et du manifeste de chaque module actif.
 */
final class ComposantsTiers
{
    public function __construct(
        private readonly string $racine,
        private readonly ModuleRegistry $modules,
    ) {
    }

    /** @return list<array{nom: string, version: string, licence: string, url: ?string}> */
    public function bibliotheques(): array
    {
        $donnees = json_decode((string) @file_get_contents($this->racine.'/vendor/composer/installed.json'), true);
        if (!\is_array($donnees)) {
            return [];
        }
        $paquets = \is_array($donnees['packages'] ?? null) ? $donnees['packages'] : (array_is_list($donnees) ? $donnees : []);
        $developpement = \is_array($donnees['dev-package-names'] ?? null) ? $donnees['dev-package-names'] : [];
        $liste = [];
        foreach ($paquets as $paquet) {
            if (!\is_array($paquet) || !\is_string($paquet['name'] ?? null) || \in_array($paquet['name'], $developpement, true)) {
                continue;
            }
            $licences = array_filter(\is_array($paquet['license'] ?? null) ? $paquet['license'] : [], 'is_string');
            $liste[] = [
                'nom' => $paquet['name'],
                'version' => ltrim((string) ($paquet['version'] ?? ''), 'v'),
                'licence' => [] === $licences ? '—' : implode(' ou ', $licences),
                'url' => self::adresse($paquet),
            ];
        }
        usort($liste, static fn (array $a, array $b): int => strcmp($a['nom'], $b['nom']));

        return $liste;
    }

    /** @return list<array{nom: string, version: ?string, licence: string, url: string, usage: string, composant: ?string}> composant : libellé du module, null pour le noyau */
    public function autres(): array
    {
        $liste = [];
        try {
            foreach (LecteurManifeste::lireFichier($this->racine.'/src/Core/noyau.json')->composants as $composant) {
                $liste[] = $composant + ['composant' => null];
            }
        } catch (ManifesteInvalide|\RuntimeException) {
        }
        foreach ($this->modules->actifs() as $module) {
            if (!$module instanceof ModuleAbstrait) {
                continue;
            }
            try {
                foreach ($module->manifeste()->composants ?? [] as $composant) {
                    $liste[] = $composant + ['composant' => $module->libelle()];
                }
            } catch (ManifesteInvalide) {
            }
        }

        return $liste;
    }

    /** @param array<mixed> $paquet */
    private static function adresse(array $paquet): ?string
    {
        foreach ([$paquet['homepage'] ?? null, \is_array($paquet['source'] ?? null) ? ($paquet['source']['url'] ?? null) : null] as $adresse) {
            if (\is_string($adresse) && str_starts_with($adresse, 'https://')) {
                return preg_replace('/\.git$/', '', $adresse);
            }
        }

        return null;
    }
}
