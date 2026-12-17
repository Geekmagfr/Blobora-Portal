<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Écart de dépense entre deux périodes, partagé entre effet volume et effet prix
 * (SPECIFICATION §8) : avec P = dépense / volume, effet volume = (V₁ − V₀) × P₀ et
 * effet prix = (P₁ − P₀) × V₁. Au centime, l'effet volume est arrondi au plus proche et
 * l'effet prix en est le complément : effet volume + effet prix = écart, exactement.
 * Les volumes sont des entiers dans une unité au choix de l'appelant (Wh, litres…).
 */
final readonly class EffetsVolumePrix
{
    private function __construct(
        public int $ecart,
        public int $effetVolume,
        public int $effetPrix,
    ) {
    }

    /**
     * @param int $depense0 dépense de la période de référence, en centimes
     * @param int $volume0  volume de la période de référence, strictement positif
     *
     * @throws \InvalidArgumentException volume de référence nul ou valeur négative : pas de prix moyen
     */
    public static function calculer(int $depense0, int $volume0, int $depense1, int $volume1): self
    {
        if ($volume0 <= 0 || $volume1 < 0 || $depense0 < 0 || $depense1 < 0) {
            throw new \InvalidArgumentException('volume');
        }
        $ecart = $depense1 - $depense0;
        $effetVolume = self::arrondir(($volume1 - $volume0) * $depense0, $volume0);

        return new self($ecart, $effetVolume, $ecart - $effetVolume);
    }

    /** Quotient entier arrondi au plus proche, les demis s'éloignant de zéro. */
    private static function arrondir(int $numerateur, int $denominateur): int
    {
        $absolu = intdiv(2 * abs($numerateur) + $denominateur, 2 * $denominateur);

        return $numerateur < 0 ? -$absolu : $absolu;
    }
}
