<?php

declare(strict_types=1);

namespace PortailAsso\Core\Install;

/** Étapes de l'installation, dans l'ordre d'exécution (INSTALLATION.md §6). */
enum Etape: string
{
    case Connexion = 'connexion';
    case Configuration = 'configuration';
    case MigrationsNoyau = 'migrations_noyau';
    case MigrationsModules = 'migrations_modules';
    case Administrateur = 'administrateur';
    case Parametres = 'parametres';
    case Repertoires = 'repertoires';
    case Demo = 'demo';
    case Controle = 'controle';
    case Verrou = 'verrou';

    /** @return list<self> */
    public static function ordre(): array
    {
        return self::cases();
    }
}
