<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Fixtures\ModuleDependant;

use PortailAsso\Core\Kernel\Module\ModuleAbstrait;

/** Module factice qui dépend du module "essai" (ordre d'activation, dépendances manquantes). */
final class Module extends ModuleAbstrait
{
    public function __construct(private readonly string $contrainte = '>=1.0')
    {
    }

    public function id(): string
    {
        return 'dependant';
    }

    public function libelle(): string
    {
        return 'Module dépendant';
    }

    public function version(): string
    {
        return '0.1.0';
    }

    public function dependances(): array
    {
        return ['core' => '>=0.1', 'essai' => $this->contrainte];
    }

    public function permissions(): array
    {
        return ['dependant.voir' => 'Voir'];
    }

    public function matrice(): array
    {
        return ['lecteur' => ['dependant.voir'], 'benevole' => ['dependant.voir']];
    }

    public function menu(): array
    {
        return [['libelle' => 'Dépendant', 'route' => 'dependant.voir', 'ordre' => 10]];
    }
}
