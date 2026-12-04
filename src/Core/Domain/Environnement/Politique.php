<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Environnement;

/**
 * Politiques par défaut (environnements.md §6) : 4 politiques pour 5 environnements,
 * recette et qualification partageant la même.
 */
enum Politique: string
{
    case Production = 'production';
    case Preproduction = 'preproduction';
    case Test = 'test';
    case Developpement = 'developpement';

    public function modeParDefaut(Effet $effet): ModeEffet
    {
        if (self::Production === $this) {
            return ModeEffet::Reel;
        }

        return match ($effet) {
            // En développement, le SMTP de docker compose est Mailpit : le courriel ne quitte pas le poste.
            Effet::Courriel => self::Developpement === $this ? ModeEffet::Reel : ModeEffet::Simule,
            Effet::ServiceExterne, Effet::DocumentOfficiel => ModeEffet::Simule,
            Effet::IndexationPublique => ModeEffet::Bloque,
        };
    }
}
