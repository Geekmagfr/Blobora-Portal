<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel\Module;

/**
 * Modules d'autres auteurs rangés dans `extensions/<id>/` (ADR 0037, docs/specifications/modules.md §4).
 *
 * - **Découverte** : seul `module.json` est lu. Aucun fichier PHP du module n'est inclus tant que
 *   l'administrateur ne l'a pas accepté : un module non accepté ne peut rien exécuter.
 * - **Chargement** d'un module accepté : chargeur PSR-4 limité à son espace de noms et à son
 *   dossier `src/`, puis instanciation de `<espace_de_noms>Module`.
 */
final class Extensions
{
    /** @var array<string, Manifeste> */
    private array $manifestes = [];

    /** @var array<string, list<string>> dossier => erreurs */
    private array $erreurs = [];

    public function __construct(private readonly string $dossier)
    {
        $dossiers = is_dir($dossier) ? (glob(rtrim($dossier, '/').'/*', GLOB_ONLYDIR) ?: []) : [];
        sort($dossiers);
        foreach ($dossiers as $chemin) {
            $nom = basename($chemin);
            if (str_starts_with($nom, '.') || str_starts_with($nom, '_')) {
                continue;
            }
            try {
                $manifeste = LecteurManifeste::dansDossier($chemin);
            } catch (ManifesteInvalide $e) {
                $this->erreurs[$nom] = $e->erreurs;
                continue;
            }
            if (null === $manifeste) {
                $this->erreurs[$nom] = ['module.json absent'];
                continue;
            }
            $erreurs = self::controler($nom, $manifeste, $chemin);
            if ([] !== $erreurs) {
                $this->erreurs[$nom] = $erreurs;
                continue;
            }
            $this->manifestes[$manifeste->id] = $manifeste;
        }
    }

    /** @return array<string, Manifeste> modules tiers lisibles, par identifiant */
    public function manifestes(): array
    {
        return $this->manifestes;
    }

    /** @return array<string, list<string>> dossiers écartés et leurs erreurs */
    public function erreurs(): array
    {
        return $this->erreurs;
    }

    /**
     * Charge un module tiers accepté : enregistre son chargeur, inclut sa classe et la vérifie.
     *
     * @throws \RuntimeException module mal construit
     */
    public function charger(string $id): ModuleInterface
    {
        $manifeste = $this->manifestes[$id] ?? throw new \RuntimeException(sprintf('Module tiers « %s » introuvable.', $id));
        $prefixe = (string) $manifeste->espaceDeNoms;
        $source = realpath((string) $manifeste->dossier.'/src');
        if (false === $source) {
            throw new \RuntimeException('dossier src/ absent');
        }
        spl_autoload_register(static function (string $classe) use ($prefixe, $source): void {
            if (!str_starts_with($classe, $prefixe)) {
                return;
            }
            $relatif = str_replace('\\', '/', substr($classe, \strlen($prefixe)));
            if (1 !== preg_match('#^[A-Za-z0-9_/]+$#', $relatif) || str_contains($relatif, '..')) {
                return;
            }
            $fichier = realpath($source.'/'.$relatif.'.php');
            // Jamais en dehors du dossier src/ du module.
            if (false !== $fichier && str_starts_with($fichier, $source.\DIRECTORY_SEPARATOR)) {
                require_once $fichier;
            }
        });
        $classe = $prefixe.'Module';
        if (!class_exists($classe) || !is_subclass_of($classe, ModuleAbstrait::class)) {
            throw new \RuntimeException(sprintf('src/Module.php doit définir %s, qui étend ModuleAbstrait', $classe));
        }
        $module = new $classe();
        if ($module->id() !== $id) {
            throw new \RuntimeException(sprintf('la classe annonce « %s » au lieu de « %s »', $module->id(), $id));
        }

        return $module;
    }

    /** @return list<string> */
    private static function controler(string $nom, Manifeste $manifeste, string $chemin): array
    {
        $erreurs = [];
        if ($manifeste->id !== $nom) {
            $erreurs[] = sprintf('l\'id « %s » doit être le nom du dossier (%s)', $manifeste->id, $nom);
        }
        if (\in_array($manifeste->id, Manifeste::IDENTIFIANTS_RESERVES, true)) {
            $erreurs[] = sprintf('l\'identifiant « %s » est réservé aux modules officiels', $manifeste->id);
        }
        if (null === $manifeste->espaceDeNoms) {
            $erreurs[] = 'espace_de_noms obligatoire pour un module tiers (ex. "Rustine\\\\Parrainage\\\\")';
        }
        if (!$manifeste->distribue) {
            $erreurs[] = 'distribue : réservé aux modules officiels';
        }
        if (null !== $manifeste->cleRevue) {
            $erreurs[] = 'cle_revue : réservé au noyau (noyau.json)';
        }
        if (!is_file($chemin.'/src/Module.php')) {
            $erreurs[] = 'src/Module.php absent';
        }

        return $erreurs;
    }
}
