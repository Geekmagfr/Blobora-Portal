<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Domain;

/**
 * Statut de possession d'un jouet (SPECIFICATION §4.2.4) : calculé, jamais saisi.
 * Ordre : corbeille > sorti > prêté > en possession. `statut_cache` n'en garde qu'une copie.
 */
enum StatutJouet: string
{
    case EnPossession = 'en_possession';
    case Prete = 'prete';
    case Donne = 'donne';
    case Vendu = 'vendu';
    case Archive = 'archive';
    case Corbeille = 'corbeille';

    public static function calculer(bool $dansLaCorbeille, ?TypeSortie $sortie, bool $pretEnCours): self
    {
        return match (true) {
            $dansLaCorbeille => self::Corbeille,
            TypeSortie::Donne === $sortie => self::Donne,
            TypeSortie::Vendu === $sortie => self::Vendu,
            TypeSortie::Archive === $sortie => self::Archive,
            $pretEnCours => self::Prete,
            default => self::EnPossession,
        };
    }

    public function estSorti(): bool
    {
        return \in_array($this, [self::Donne, self::Vendu, self::Archive], true);
    }

    /** Valeur gardée dans `statut_cache` (la corbeille se lit dans `supprime_le`). */
    public function cache(): string
    {
        return self::Corbeille === $this ? self::EnPossession->value : $this->value;
    }
}
