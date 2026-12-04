<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Environnement;

/** Ce que devient un effet dans l'environnement courant (environnements.md §5.2). */
enum ModeEffet: string
{
    /** L'effet se produit normalement. */
    case Reel = 'reel';

    /** Remplacé par un équivalent sans conséquence : courriel redirigé, envoi retenu, « SPÉCIMEN ». */
    case Simule = 'simule';

    /** L'effet ne se produit pas ; il est journalisé (journal technique). */
    case Bloque = 'bloque';

    /** Plus le rang est élevé, plus le mode laisse passer. */
    public function rang(): int
    {
        return match ($this) {
            self::Bloque => 0,
            self::Simule => 1,
            self::Reel => 2,
        };
    }

    public function libelle(): string
    {
        return 'core.environnement.modes.'.$this->value;
    }
}
