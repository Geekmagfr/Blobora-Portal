<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/** Famille d'objets (Vélo, Accessoire…), qui fixe le préfixe des codes : VELO-000123. */
final readonly class Famille
{
    public function __construct(
        public int $id,
        public string $code,
        public string $libelle,
        public string $prefixeCode,
        public int $prochainNumero,
        public bool $pretable,
        public int $ordre,
        public bool $actif,
        public int $version,
    ) {
    }

    /** Le préfixe est figé dès qu'un code a été attribué : les étiquettes déjà collées doivent rester valables. */
    public function prefixeModifiable(): bool
    {
        return 1 === $this->prochainNumero;
    }

    /** Code d'objet pour un numéro : VELO-000123. */
    public function codeObjet(int $numero): string
    {
        return sprintf('%s-%06d', $this->prefixeCode, $numero);
    }
}
