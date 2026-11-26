<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/** Objet suivi à l'unité (vélo, accessoire…) : champs du noyau fixe (SPECIFICATION.md §4.4). */
final readonly class Objet
{
    public function __construct(
        public int $id,
        public string $code,
        public int $familleId,
        public int $categorieId,
        public string $designation,
        public ?string $marque,
        public ?string $modele,
        public ?string $couleur,
        public ?string $numeroSerie,
        public ?string $numeroMarquage,
        public ?string $taille,
        public int $etatId,
        public int $destinationId,
        public string $detention,
        public int $lieuId,
        public \DateTimeImmutable $dateEntree,
        public int $modeEntreeId,
        public ?string $prixVenteEnvisage,
        public ?string $commentaire,
        public Disponibilite $disponibilite,
        public int $version,
        public bool $supprime,
        public ?int $provenanceId = null,
        public ?int $proprietaireId = null,
        public ?EtapeConfie $etapeConfie = null,
        public ?\DateTimeImmutable $donProposeLe = null,
        public ?int $donProposePar = null,
        public ?int $sortieId = null,
        /** @var array<string, mixed> valeurs des champs personnalisés (SPECIFICATION.md §7.1) */
        public array $champsPerso = [],
        /** Fiche ajoutée rapidement, complétée par des valeurs par défaut (ADR 0027) */
        public bool $aCompleter = false,
    ) {
    }

    public function estConfie(): bool
    {
        return 'confie' === $this->detention;
    }

    /** Faits connus de l'objet lui-même ; les prêts et interventions s'y ajouteront (phases 10, 11). */
    public function faitsDisponibilite(): FaitsDisponibilite
    {
        return new FaitsDisponibilite(dansLaCorbeille: $this->supprime, sorti: null !== $this->sortieId, confie: $this->estConfie(), etapeConfie: $this->etapeConfie);
    }

    /** Sorti définitivement par une sortie (vente, don…) : archivé, non modifiable par un bénévole. */
    public function estArchive(): bool
    {
        return null !== $this->sortieId;
    }
}
