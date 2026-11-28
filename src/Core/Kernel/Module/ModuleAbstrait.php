<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Module;

use PortailAsso\Core\Kernel\Container;
use PortailAsso\Core\Kernel\Http\RouteCollection;

/**
 * Implémentation par défaut : un module n'a à redéfinir que ce qu'il utilise.
 * Les dossiers sont déduits de l'emplacement de la classe Module.php.
 */
abstract class ModuleAbstrait implements ModuleInterface
{
    private ?Manifeste $manifeste = null;
    private bool $manifesteLu = false;

    /**
     * Manifeste `module.json` posé à côté de Module.php (ADR 0036), ou null.
     *
     * @throws ManifesteInvalide
     */
    public function manifeste(): ?Manifeste
    {
        if (!$this->manifesteLu) {
            $this->manifeste = LecteurManifeste::dansDossier($this->dossierModule());
            $this->manifesteLu = true;
        }

        return $this->manifeste;
    }

    public function id(): string
    {
        return $this->manifesteObligatoire()->id;
    }

    public function libelle(): string
    {
        return $this->manifesteObligatoire()->nom;
    }

    public function version(): string
    {
        return $this->manifesteObligatoire()->version;
    }

    public function dependances(): array
    {
        $manifeste = $this->manifeste();

        return null === $manifeste ? ['core' => '>=0.1'] : $manifeste->contraintes();
    }

    public function routes(RouteCollection $routes): void
    {
    }

    public function services(Container $conteneur): void
    {
    }

    public function permissions(): array
    {
        return [];
    }

    public function matrice(): array
    {
        return [];
    }

    public function espace(): ?array
    {
        return null;
    }

    public function menu(): array
    {
        return [];
    }

    public function tuiles(Container $conteneur): array
    {
        return [];
    }

    public function aFaire(Container $conteneur): array
    {
        return [];
    }

    public function actionsRapides(): array
    {
        return [];
    }

    public function recherches(Container $conteneur): array
    {
        return [];
    }

    public function widgets(Container $conteneur): array
    {
        return [];
    }

    public function taches(Container $conteneur): array
    {
        return [];
    }

    public function liensTiers(Container $conteneur): array
    {
        return [];
    }

    public function commandes(Container $conteneur): array
    {
        return [];
    }

    public function ciblesChamps(Container $conteneur): array
    {
        return [];
    }

    public function corbeilles(Container $conteneur): array
    {
        return [];
    }

    public function publications(Container $conteneur): array
    {
        return [];
    }

    public function evenements(): array
    {
        return [];
    }

    public function destinations(Container $conteneur): array
    {
        return [];
    }

    public function jeuxDemo(Container $conteneur): array
    {
        return [];
    }

    public function controles(Container $conteneur): array
    {
        return [];
    }

    public function referencesListes(Container $conteneur): array
    {
        return [];
    }

    public function dossierMigrations(): ?string
    {
        $dossier = $this->racineProjet().'/migrations/'.$this->id();

        return is_dir($dossier) ? $dossier : null;
    }

    public function dossierTemplates(): ?string
    {
        $dossier = $this->racineProjet().'/templates/modules/'.$this->id();

        return is_dir($dossier) ? $dossier : null;
    }

    public function dossierTraductions(): ?string
    {
        return null;
    }

    public function dossierAide(): ?string
    {
        $dossier = \dirname((string) (new \ReflectionClass($this))->getFileName()).'/Aide';

        return is_dir($dossier) ? $dossier : null;
    }

    /** Dossier du module : celui de sa classe Module.php. */
    protected function dossierModule(): string
    {
        return \dirname((string) (new \ReflectionClass($this))->getFileName());
    }

    private function manifesteObligatoire(): Manifeste
    {
        return $this->manifeste() ?? throw new ManifesteInvalide($this->dossierModule().'/module.json', ['fichier absent : un module déclare son identité dans module.json']);
    }

    protected function racineProjet(): string
    {
        // src/Modules/<Nom>/Module.php → racine du projet trois niveaux au-dessus de src/
        $fichier = (new \ReflectionClass($this))->getFileName();

        return \dirname((string) $fichier, 4);
    }
}
