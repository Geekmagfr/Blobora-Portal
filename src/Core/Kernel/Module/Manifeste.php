<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel\Module;

use Blobora\Core\Domain\Environnement\EnvironnementPortail;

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
    public const IDENTIFIANTS_RESERVES = ['core', 'stock', 'caisse', 'adherents', 'messagerie', 'aide', 'dons', 'vestiaire_enfants', 'catalogue_blobora', 'wiki', 'cloud'];

    /**
     * @param array<string, string> $dependances autres modules requis : id => contrainte
     * @param array{nom: string, url: ?string} $auteur
     * @param array<string, string> $liens site, depot, signaler, documentation
     * @param list<string> $catalogue adresses du catalogue des versions, dans l'ordre
     * @param list<string> $servicesExternes services contactés (transparence, RGPD)
     * @param array<string, array{singulier: string, pluriel: string, un: string}> $vocabulaire termes du noyau que le module propose de remplacer (§17 bis)
     * @param list<string> $effets effets hors du portail que produit le module (ADR 0043) : valeurs de {@see \Blobora\Core\Domain\Environnement\Effet}
     * @param list<EnvironnementPortail>|null $environnements environnements où le module fonctionne (ADR 0045) ; null : tous
     * @param bool $distribue faux : module officiel absent des archives et du catalogue publiés (outil du mainteneur, ADR 0047)
     * @param ?string $cleRevue noyau seulement : clé publique de la revue Blobora (ADR 0046)
     * @param list<array{nom: string, licence: string, url: string, usage: string, version: ?string}> $composants
     *                                                                                                            logiciels tiers que le composant embarque ou utilise hors de Composer (script, outil du système,
     *                                                                                                            bibliothèque C) : crédités dans À propos ; les bibliothèques Composer le sont automatiquement
     * @param array<string, string> $qualitesTiers qualités des tiers que le module apporte : code => libellé (ADR 0055)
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
        public readonly ?array $environnements = null,
        public readonly bool $distribue = true,
        public readonly ?string $cleRevue = null,
        public readonly array $composants = [],
        public readonly array $qualitesTiers = [],
    ) {
    }

    /** Le module a-t-il le droit d'exister dans cet environnement (ADR 0045) ? */
    public function fonctionneEn(EnvironnementPortail $environnement): bool
    {
        return null === $this->environnements || \in_array($environnement, $this->environnements, true);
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
