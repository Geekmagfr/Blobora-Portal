<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Ligne financière d'un chantier, réduite à ce qui sert aux calculs. */
final readonly class Ligne
{
    public function __construct(
        public int $id,
        public NatureLigne $nature,
        public int $montant,
        public ?string $etat = null,
        public bool $solde = false,
        public ?int $devisId = null,
    ) {
    }

    /** @param array<string, mixed> $l ligne de `maison_patrimoine_lignes` */
    public static function depuisBase(array $l): self
    {
        return new self((int) $l['id'], NatureLigne::from((string) $l['nature']), Montant::depuisBase($l['montant']) ?? 0,
            null === $l['etat'] ? null : (string) $l['etat'], 1 === (int) $l['solde'], null === $l['devis_id'] ? null : (int) $l['devis_id']);
    }

    public function estDevisRetenu(): bool
    {
        return NatureLigne::Devis === $this->nature && NatureLigne::RETENU === $this->etat;
    }
}
