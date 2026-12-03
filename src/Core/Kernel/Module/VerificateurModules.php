<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel\Module;

use Blobora\Core\Infrastructure\Fichiers\AssainisseurSvg;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Traducteur;

/**
 * Contrôles de `bin/console modules:verifier`, lancés par la CI
 * (docs/specifications/modules.md §11) : manifeste valide et cohérent avec le code,
 * contrat et noyau compatibles, icône propre, libellés traduits, dépendances connues.
 * Aucune base de données n'est nécessaire.
 */
final class VerificateurModules
{
    /** Méthodes dont la valeur vient du manifeste : un module ne les redéfinit pas. */
    private const DECLARE_DANS_LE_MANIFESTE = ['id', 'libelle', 'version', 'dependances', 'manifeste'];

    public function __construct(
        private readonly string $racine,
        private readonly Traducteur $traducteur,
        private readonly AssainisseurSvg $assainisseur = new AssainisseurSvg(),
    ) {
    }

    /**
     * @return array{erreurs: list<string>, controles: int} erreurs préfixées par le composant
     */
    public function verifier(): array
    {
        $erreurs = [];
        $controles = 0;

        // Noyau
        try {
            $noyau = LecteurManifeste::lireFichier($this->racine.'/src/Core/noyau.json');
            ++$controles;
            if ('core' !== $noyau->id) {
                $erreurs[] = 'core : noyau.json doit porter l\'id « core »';
            }
            if (Kernel::VERSION !== $noyau->version) {
                $erreurs[] = sprintf('core : noyau.json annonce %s, Kernel::VERSION vaut %s', $noyau->version, Kernel::VERSION);
            }
            $erreurs = [...$erreurs, ...$this->verifierIcone('core', $noyau)];
            $erreurs = [...$erreurs, ...$this->verifierLibelles('core', $noyau)];
        } catch (ManifesteInvalide $e) {
            $erreurs[] = 'core : '.implode(' ; ', $e->erreurs);
        }

        // Modules officiels
        $manifestes = [];
        ModuleRegistry::enregistrerChargeur($this->racine.'/src/Modules'); // hors de Composer (ADR 0041)
        $fichiers = glob($this->racine.'/src/Modules/*/Module.php') ?: [];
        sort($fichiers);
        foreach ($fichiers as $fichier) {
            $dossier = \dirname($fichier);
            $nom = basename($dossier);
            ++$controles;
            try {
                $manifeste = LecteurManifeste::dansDossier($dossier);
            } catch (ManifesteInvalide $e) {
                $erreurs[] = $nom.' : '.implode(' ; ', $e->erreurs);
                continue;
            }
            if (null === $manifeste) {
                $erreurs[] = $nom.' : module.json absent';
                continue;
            }
            $manifestes[$manifeste->id] = $manifeste;
            $erreurs = [...$erreurs, ...$this->verifierModule($nom, $manifeste)];
        }

        foreach ($manifestes as $id => $manifeste) {
            foreach (array_keys($manifeste->dependances) as $dependance) {
                if (!isset($manifestes[$dependance])) {
                    $erreurs[] = sprintf('%s : dépendance « %s » inconnue', $id, $dependance);
                } elseif (!ModuleRegistry::satisfait($manifestes[$dependance]->version, $manifeste->dependances[$dependance])) {
                    $erreurs[] = sprintf('%s : demande %s %s, présent en %s', $id, $dependance, $manifeste->dependances[$dependance], $manifestes[$dependance]->version);
                }
            }
        }

        return ['erreurs' => $erreurs, 'controles' => $controles];
    }

    /** @return list<string> */
    private function verifierModule(string $nom, Manifeste $manifeste): array
    {
        $erreurs = [];
        $id = $manifeste->id;
        if (strtolower($nom) !== $id) {
            $erreurs[] = sprintf('%s : l\'id « %s » doit correspondre au dossier (%s)', $nom, $id, strtolower($nom));
        }
        if (!\in_array($manifeste->contrat, Manifeste::CONTRATS_ACCEPTES, true)) {
            $erreurs[] = sprintf('%s : contrat %d non pris en charge (acceptés : %s)', $id, $manifeste->contrat, implode(', ', Manifeste::CONTRATS_ACCEPTES));
        }
        if (!ModuleRegistry::satisfait(Kernel::VERSION, $manifeste->noyau)) {
            $erreurs[] = sprintf('%s : demande le noyau %s, présent en %s', $id, $manifeste->noyau, Kernel::VERSION);
        }

        $classe = 'Blobora\\Modules\\'.$nom.'\\Module';
        if (!class_exists($classe)) {
            $erreurs[] = sprintf('%s : classe %s introuvable', $id, $classe);
        } else {
            $reflexion = new \ReflectionClass($classe);
            if (!$reflexion->isSubclassOf(ModuleAbstrait::class)) {
                $erreurs[] = sprintf('%s : Module doit étendre ModuleAbstrait (contrat stable, ADR 0036)', $id);
            }
            foreach (self::DECLARE_DANS_LE_MANIFESTE as $methode) {
                if ($reflexion->hasMethod($methode) && $reflexion->getMethod($methode)->getDeclaringClass()->getName() === $classe) {
                    $erreurs[] = sprintf('%s : %s() est lu dans module.json, la classe ne doit pas la redéfinir', $id, $methode);
                }
            }
        }

        return [...$erreurs, ...$this->verifierIcone($id, $manifeste), ...$this->verifierLibelles($id, $manifeste), ...$this->verifierNotes($id, $manifeste)];
    }

    /** @return list<string> */
    private function verifierIcone(string $id, Manifeste $manifeste): array
    {
        $chemin = $manifeste->cheminIcone();
        if (null === $chemin || !is_file($chemin)) {
            return [sprintf('%s : icône %s introuvable', $id, (string) $manifeste->icone)];
        }
        $svg = $this->assainisseur->assainir((string) file_get_contents($chemin));
        if (null === $svg) {
            return [sprintf('%s : %s n\'est pas un SVG lisible', $id, (string) $manifeste->icone)];
        }
        $erreurs = [];
        foreach ($this->assainisseur->retires() as $retire) {
            $erreurs[] = sprintf('%s : %s retiré de l\'icône (non autorisé)', $id, $retire);
        }
        if (!str_contains($svg, 'viewBox="')) {
            $erreurs[] = sprintf('%s : l\'icône doit avoir un viewBox (carré)', $id);
        }

        return $erreurs;
    }

    /**
     * Notes de version (§6.1) : obligatoires pour un module officiel, la plus récente étant sa version.
     *
     * @return list<string>
     */
    private function verifierNotes(string $id, Manifeste $manifeste): array
    {
        try {
            $notes = LecteurVersions::dansDossier((string) $manifeste->dossier);
        } catch (ManifesteInvalide $e) {
            return array_map(static fn (string $erreur): string => sprintf('%s : versions.json : %s', $id, $erreur), $e->erreurs);
        }
        if ([] === $notes) {
            return [sprintf('%s : versions.json absent (notes de version du module)', $id)];
        }
        if ($notes[0]['version'] !== $manifeste->version) {
            return [sprintf('%s : versions.json commence par %s, le manifeste annonce %s', $id, $notes[0]['version'], $manifeste->version)];
        }

        return [];
    }

    /** @return list<string> */
    private function verifierLibelles(string $id, Manifeste $manifeste): array
    {
        $erreurs = [];
        foreach (['nom' => $manifeste->nom, 'description' => $manifeste->description] as $champ => $valeur) {
            // Une clé de traduction (« stock.module.nom ») doit exister ; un texte libre (module tiers) est accepté.
            if (1 === preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/', $valeur) && !$this->traducteur->existe($valeur)) {
                $erreurs[] = sprintf('%s : traduction « %s » (%s) absente', $id, $valeur, $champ);
            }
        }

        return $erreurs;
    }
}
