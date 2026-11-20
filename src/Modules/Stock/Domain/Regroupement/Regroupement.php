<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Regroupement;

/** Ensemble ou lot : référence des objets existants, sans dupliquer leurs données (SPECIFICATION.md §13). */
final readonly class Regroupement
{
    public function __construct(
        public int $id,
        public TypeRegroupement $type,
        public string $code,
        public string $nom,
        public ?string $description,
        public StatutRegroupement $statut,
        public int $version,
    ) {
    }

    /** Code lisible dérivé de l'identifiant (« ENS-000003 »). */
    public static function codeDe(TypeRegroupement $type, int $id): string
    {
        return $type->prefixe().'-'.str_pad((string) $id, 6, '0', \STR_PAD_LEFT);
    }

    public function estActif(): bool
    {
        return StatutRegroupement::Actif === $this->statut;
    }

    public function estEnsemble(): bool
    {
        return TypeRegroupement::Ensemble === $this->type;
    }
}
