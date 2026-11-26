<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Module;

/** Niveau d'un élément « À faire » de l'accueil : sert au tri et à la pastille. */
enum Urgence: string
{
    case Urgent = 'urgent';
    case Attention = 'attention';
    case Information = 'information';

    public function rang(): int
    {
        return match ($this) {
            self::Urgent => 0,
            self::Attention => 1,
            self::Information => 2,
        };
    }
}
