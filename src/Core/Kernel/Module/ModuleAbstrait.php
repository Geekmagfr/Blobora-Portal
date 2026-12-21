<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel\Module;

use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Http\RouteCollection;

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
            $this->manifeste = LecteurManifeste::dansDossier($this->dossierRacine());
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

    public function liensEnfants(Container $conteneur): array
    {
        return [];
    }

    public function anonymisationComptes(Container $conteneur): array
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

    public function photosRestreintes(): array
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

    public function profilsApplications(): array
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

    /*
     * Un module regroupe tout dans son propre dossier (ADR 0041, docs/DEVELOPPER_UN_MODULE.md) :
     * - module officiel : src/Modules/<Nom>/{module.json, Module.php, Aide/, migrations/, templates/,
     *   translations/} ;
     * - module tiers (ADR 0037) : extensions/<id>/{module.json, src/Module.php, Aide/, migrations/,
     *   templates/, translations/, public/}.
     * Remplacer ce dossier suffit donc à installer ou mettre à jour le module.
     */

    public function dossierMigrations(): ?string
    {
        $dossier = $this->dossierRacine().'/migrations';

        return is_dir($dossier) ? $dossier : null;
    }

    public function dossierTemplates(): ?string
    {
        $dossier = $this->dossierRacine().'/templates';

        return is_dir($dossier) ? $dossier : null;
    }

    public function dossierTraductions(): ?string
    {
        $dossier = $this->dossierRacine().'/translations';

        return is_dir($dossier) ? $dossier : null;
    }

    public function dossierAide(): ?string
    {
        $dossier = $this->dossierRacine().'/Aide';

        return is_dir($dossier) ? $dossier : null;
    }

    /** Dossier de la classe Module.php. */
    protected function dossierModule(): string
    {
        return \dirname((string) (new \ReflectionClass($this))->getFileName());
    }

    /** Dossier qui porte module.json : celui de Module.php (officiel) ou son parent (extensions/<id>/src/Module.php). */
    protected function dossierRacine(): string
    {
        $dossier = $this->dossierModule();
        if (!is_file($dossier.'/module.json') && 'src' === basename($dossier) && is_file(\dirname($dossier).'/module.json')) {
            return \dirname($dossier);
        }

        return $dossier;
    }

    /** Vrai pour un module tiers rangé dans extensions/<id>/. */
    protected function estExtension(): bool
    {
        return $this->dossierRacine() !== $this->dossierModule();
    }

    private function manifesteObligatoire(): Manifeste
    {
        return $this->manifeste() ?? throw new ManifesteInvalide($this->dossierRacine().'/module.json', ['fichier absent : un module déclare son identité dans module.json']);
    }

    protected function racineProjet(): string
    {
        // src/Modules/<Nom>/Module.php → racine du projet trois niveaux au-dessus de src/
        $fichier = (new \ReflectionClass($this))->getFileName();

        return \dirname((string) $fichier, 4);
    }
}
