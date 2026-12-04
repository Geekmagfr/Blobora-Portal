<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Environnement;

/**
 * Environnement du portail (docs/specifications/environnements.md, ADR 0043) :
 * le portail réel ou une copie d'essai. Déclaré dans var/config.php, jamais en base.
 *
 * À ne pas confondre avec le mode d'exécution technique (`app.env`,
 * {@see \Blobora\Core\Kernel\Environnement}) : traces, gabarits, transports de test.
 */
enum EnvironnementPortail: string
{
    case Production = 'production';
    case Preproduction = 'preproduction';
    case Recette = 'recette';
    case Qualification = 'qualification';
    case Developpement = 'developpement';

    /** Valeur de la configuration, sans accent ni tolérance : une faute empêche le démarrage. */
    public static function depuisConfiguration(string $valeur): ?self
    {
        return self::tryFrom($valeur);
    }

    public function estProduction(): bool
    {
        return self::Production === $this;
    }

    public function estDeveloppement(): bool
    {
        return self::Developpement === $this;
    }

    public function politique(): Politique
    {
        return match ($this) {
            self::Production => Politique::Production,
            self::Preproduction => Politique::Preproduction,
            self::Recette, self::Qualification => Politique::Test,
            self::Developpement => Politique::Developpement,
        };
    }

    /** Clé de traduction du libellé (« Pré-production »). */
    public function libelle(): string
    {
        return 'core.environnement.noms.'.$this->value;
    }
}
