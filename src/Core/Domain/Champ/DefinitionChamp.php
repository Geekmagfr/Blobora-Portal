<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Champ;

/**
 * Définition d'un champ personnalisé (table `champs_definitions`). Les options
 * sont normalisées : `valeurs` (liste, sélection multiple), `min`, `max`
 * (nombre, montant) et `unite`.
 */
final readonly class DefinitionChamp
{
    /**
     * @param list<string> $valeurs
     */
    public function __construct(
        public int $id,
        public string $cible,
        public ?int $familleId,
        public ?int $categorieId,
        public string $code,
        public string $libelle,
        public ?string $aide,
        public TypeChamp $type,
        public array $valeurs,
        public ?float $min,
        public ?float $max,
        public ?string $unite,
        public bool $obligatoire,
        public bool $filtrable,
        public bool $public,
        public int $ordre,
        public bool $actif,
        public bool $systeme,
        public int $nbValeurs,
        public int $version,
    ) {
    }

    /** Le champ s'applique-t-il à une fiche de cette famille et de cette catégorie ? */
    public function sAppliqueA(?int $familleId, ?int $categorieId): bool
    {
        return (null === $this->familleId || $this->familleId === $familleId)
            && (null === $this->categorieId || $this->categorieId === $categorieId);
    }

    /** Nom de la colonne virtuelle indexée d'un champ filtrable. */
    public function colonneIndex(): string
    {
        return 'cp_'.$this->code;
    }

    /** @return array<string, mixed> options telles qu'enregistrées en JSON */
    public function options(): array
    {
        return self::optionsJson($this->valeurs, $this->min, $this->max, $this->unite);
    }

    /**
     * @param list<string> $valeurs
     *
     * @return array<string, mixed>
     */
    public static function optionsJson(array $valeurs, ?float $min, ?float $max, ?string $unite): array
    {
        return array_filter([
            'valeurs' => [] === $valeurs ? null : $valeurs,
            'min' => $min,
            'max' => $max,
            'unite' => $unite,
        ], static fn (mixed $v): bool => null !== $v);
    }
}
