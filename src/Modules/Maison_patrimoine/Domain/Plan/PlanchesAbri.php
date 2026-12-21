<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/** Les sept planches A3 d'un abri à vélos, calculées d'après ses réglages. */
final class PlanchesAbri
{
    public const NOMBRE = 7;

    /** Clés des titres, dans l'ordre (`maison_patrimoine.abri.planches.*`). */
    public const TITRES = ['plan', 'plots', 'facades', 'coupe', 'murs', 'toiture', 'debit'];

    private readonly PlanchesOuvrage $ouvrage;

    private readonly PlanchesConstruction $construction;

    /** @param \Closure(string, array<string, scalar>=): string $texte */
    public function __construct(CalculAbri $calcul, \Closure $texte)
    {
        $this->ouvrage = new PlanchesOuvrage($calcul, $texte);
        $this->construction = new PlanchesConstruction($calcul, $texte);
    }

    public function planche(int $numero): Feuille
    {
        return match ($numero) {
            1 => $this->ouvrage->plan(),
            2 => $this->ouvrage->fondations(),
            3 => $this->ouvrage->facades(),
            4 => $this->ouvrage->coupe(),
            5 => $this->construction->murs(),
            6 => $this->construction->toiture(),
            7 => $this->construction->debit(),
            default => throw new \OutOfRangeException((string) $numero),
        };
    }

    /** @return list<Feuille> */
    public function toutes(): array
    {
        return array_map($this->planche(...), range(1, self::NOMBRE));
    }
}
