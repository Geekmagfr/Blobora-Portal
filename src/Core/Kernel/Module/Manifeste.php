<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel\Module;

/**
 * Manifeste déclaratif d'un module (`module.json`) ou du noyau (`noyau.json`) :
 * ce que l'on peut savoir d'un composant sans exécuter son code
 * (docs/specifications/modules.md §3, ADR 0036).
 */
final class Manifeste
{
    /** Versions du contrat de module (ModuleInterface) acceptées par ce noyau. */
    public const CONTRATS_ACCEPTES = [1];

    /** Identifiants des modules officiels existants et annoncés : refusés pour un module tiers (ADR 0037). */
    public const IDENTIFIANTS_RESERVES = ['core', 'stock', 'caisse', 'adherents', 'messagerie', 'aide', 'dons', 'vestiaire_enfants'];

    /**
     * @param array<string, string> $dependances autres modules requis : id => contrainte
     * @param array{nom: string, url: ?string} $auteur
     * @param array<string, string> $liens site, depot, signaler, documentation
     * @param list<string> $catalogue adresses du catalogue des versions, dans l'ordre
     * @param list<string> $servicesExternes services contactés (transparence, RGPD)
     * @param array<string, array{singulier: string, pluriel: string, un: string}> $vocabulaire termes du noyau que le module propose de remplacer (§17 bis)
     * @param list<string> $effets effets hors du portail que produit le module (ADR 0043) : valeurs de {@see \Blobora\Core\Domain\Environnement\Effet}
     */
    public function __construct(
        public readonly string $id,
        public readonly string $version,
        public readonly string $nom,
        public readonly string $description,
        public readonly ?string $icone,
        public readonly array $auteur,
        public readonly string $licence,
        public readonly string $noyau,
        public readonly int $contrat,
        public readonly array $dependances = [],
        public readonly bool $desactivable = true,
        public readonly ?string $aide = null,
        public readonly array $liens = [],
        public readonly array $catalogue = [],
        public readonly array $servicesExternes = [],
        public readonly ?string $espaceDeNoms = null,
        public readonly ?string $clePublique = null,
        public readonly ?string $dossier = null,
        public readonly ?string $descriptionLongue = null,
        public readonly array $vocabulaire = [],
        public readonly array $effets = [],
    ) {
    }

    /**
     * Contraintes complètes, noyau compris, au format de ModuleRegistry : ['core' => '>=1.11 <2', 'caisse' => '>=1.2'].
     *
     * @return array<string, string>
     */
    public function contraintes(): array
    {
        return ['core' => $this->noyau] + $this->dependances;
    }

    /** Chemin absolu de l'icône, ou null. */
    public function cheminIcone(): ?string
    {
        if (null === $this->icone || null === $this->dossier) {
            return null;
        }

        return $this->dossier.'/'.$this->icone;
    }

    /** Composant d'aide du module (par défaut, son identifiant). */
    public function composantAide(): string
    {
        return $this->aide ?? $this->id;
    }
}
