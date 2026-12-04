<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Domain;

/**
 * Ensemble (association fonctionnelle : un vêtement peut être dans plusieurs) ou
 * lot (contenant physique : un vêtement n'est que dans un seul lot à la fois).
 */
enum TypeRegroupement: string
{
    case Ensemble = 'ensemble';
    case Lot = 'lot';

    public function exclusif(): bool
    {
        return self::Lot === $this;
    }

    /** Chemin de la liste : /vestiaire-enfants/ensembles, /vestiaire-enfants/lots. */
    public function chemin(): string
    {
        return '/vestiaire-enfants/'.$this->value.'s';
    }

    /** Lien court : /ve/e/{code} ou /ve/l/{code}. */
    public function court(): string
    {
        return self::Ensemble === $this ? '/ve/e' : '/ve/l';
    }

    /** Opération journalisée sur le vêtement quand il entre dans le regroupement. */
    public function operationAjout(): string
    {
        return self::Ensemble === $this ? 'ensemble_ajout' : 'lot_ajout';
    }

    /** Opération journalisée sur le vêtement quand il en sort. */
    public function operationRetrait(): string
    {
        return self::Ensemble === $this ? 'ensemble_retrait' : 'lot_retrait';
    }

    public static function depuisChemin(string $pluriel): self
    {
        return self::from(rtrim($pluriel, 's'));
    }
}
