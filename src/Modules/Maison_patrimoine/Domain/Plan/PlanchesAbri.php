<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/** Les planches A3 d'un abri à vélos, calculées d'après ses réglages : sept sur plots, neuf sur une cuve. */
final class PlanchesAbri
{
    private const SUR_PLOTS = ['plan', 'plots', 'facades', 'coupe', 'murs', 'toiture', 'debit'];

    private const SUR_CUVE = ['plan', 'pieux', 'cuve', 'facades', 'coupe', 'murs', 'toiture', 'debit', 'situation'];

    private readonly PlanchesOuvrage $ouvrage;

    private readonly PlanchesConstruction $construction;

    private readonly PlanchesCuve $cuve;

    /** @param \Closure(string, array<string, scalar>=): string $texte */
    public function __construct(private readonly CalculAbri $calcul, \Closure $texte)
    {
        $this->ouvrage = new PlanchesOuvrage($calcul, $texte);
        $this->construction = new PlanchesConstruction($calcul, $texte);
        $this->cuve = new PlanchesCuve($calcul, $texte);
    }

    /**
     * Clés des titres, dans l'ordre (`maison_patrimoine.abri.planches.*`).
     *
     * @return list<string>
     */
    public static function titres(CalculAbri $calcul): array
    {
        return null === $calcul->cuve ? self::SUR_PLOTS : self::SUR_CUVE;
    }

    /** Numéro d'une planche, à partir de 1. */
    public static function numero(CalculAbri $calcul, string $cle): int
    {
        $rang = array_search($cle, self::titres($calcul), true);

        return false === $rang ? throw new \OutOfRangeException($cle) : $rang + 1;
    }

    public function planche(int $numero): Feuille
    {
        return match (self::titres($this->calcul)[$numero - 1] ?? null) {
            'plan' => $this->ouvrage->plan(),
            'plots' => $this->ouvrage->fondations(),
            'pieux' => $this->cuve->pieux(),
            'cuve' => $this->cuve->cuve(),
            'facades' => $this->ouvrage->facades(),
            'coupe' => $this->ouvrage->coupe(),
            'murs' => $this->construction->murs(),
            'toiture' => $this->construction->toiture(),
            'debit' => $this->construction->debit(),
            'situation' => $this->cuve->situation(),
            default => throw new \OutOfRangeException((string) $numero),
        };
    }

    /** @return list<Feuille> */
    public function toutes(): array
    {
        return array_map($this->planche(...), range(1, \count(self::titres($this->calcul))));
    }
}
