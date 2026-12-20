<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Enfant;

/**
 * Hébergement connu d'un enfant pour un jour (ADR 0061) : où il dort, en un
 * libellé court déjà prêt à afficher (« chez Papa »). Le tiers ou le compte qui
 * l'accueille est facultatif. Un jour inconnu n'a pas de valeur : il n'est
 * jamais deviné.
 */
final readonly class HebergementJour
{
    public const LONGUEUR_MAX = 60;

    public string $libelle;

    public function __construct(
        public \DateTimeImmutable $jour,
        string $libelle,
        public ?int $tiersId = null,
        public ?int $compteId = null,
    ) {
        $libelle = trim($libelle);
        if ('' === $libelle || mb_strlen($libelle) > self::LONGUEUR_MAX) {
            throw new \InvalidArgumentException('Libellé d\'hébergement vide ou trop long.');
        }
        $this->libelle = $libelle;
    }

    /** Clé du jour, « AAAA-MM-JJ », pour retrouver l'hébergement d'une date. */
    public function cle(): string
    {
        return $this->jour->format('Y-m-d');
    }
}
