<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Enfant;

use Blobora\Core\Domain\Enfant\AucunHebergementEnfants;
use Blobora\Core\Domain\Enfant\HebergementEnfantsInterface;
use Blobora\Tests\Integration\Stock\StockInstalle;

/** CORE-68.1 : sans module fournisseur, le contrat d'hébergement est neutre. */
final class HebergementNeutreTest extends StockInstalle
{
    public function testContratNeutreParDefaut(): void
    {
        $contrat = $this->navigateur()->kernel()->conteneur()->get(HebergementEnfantsInterface::class);

        self::assertInstanceOf(AucunHebergementEnfants::class, $contrat);
        self::assertFalse($contrat->disponible());
    }
}
