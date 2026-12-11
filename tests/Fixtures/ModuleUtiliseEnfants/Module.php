<?php

declare(strict_types=1);

namespace Blobora\Tests\Fixtures\ModuleUtiliseEnfants;

use Blobora\Core\Domain\Enfant\LiensEnfantsInterface;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\Module\ModuleAbstrait;

/**
 * Module factice qui utilise des enfants du référentiel commun (ADR 0056) :
 * les enfants listés dans $utilises ont un « coffre » qui empêche leur suppression.
 */
final class Module extends ModuleAbstrait
{
    /** @var list<int> */
    public static array $utilises = [];

    public function id(): string
    {
        return 'utilise_enfants';
    }

    public function libelle(): string
    {
        return 'Module qui utilise des enfants';
    }

    public function version(): string
    {
        return '0.1.0';
    }

    public function dependances(): array
    {
        return ['core' => '>=1.37'];
    }

    public function liensEnfants(Container $conteneur): array
    {
        return [new class implements LiensEnfantsInterface {
            public function liens(int $enfantId): array
            {
                return \in_array($enfantId, Module::$utilises, true)
                    ? [['titre' => 'famille.enfants.dans_les_modules', 'elements' => [['libelle' => 'Coffre de test', 'url' => '/coffre/'.$enfantId]]]] : [];
            }

            public function utilisations(int $enfantId): array
            {
                return \in_array($enfantId, Module::$utilises, true) ? ['famille.enfants.dans_les_modules'] : [];
            }
        }];
    }
}
