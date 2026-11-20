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
    ) {
    }
}
