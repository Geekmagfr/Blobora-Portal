<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Infrastructure\Catalogue;

use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * La clé publique du catalogue officiel livrée avec le noyau (CORE-63).
 * Un changement de clé coupe les mises à jour automatiques des portails
 * installés : il doit être voulu, documenté et faire échouer ce test.
 */
final class CleCatalogueTest extends TestCase
{
    public function testNoyauLivreLaCleDuCatalogueOfficiel(): void
    {
        $noyau = json_decode((string) file_get_contents(\dirname(__DIR__, 4).'/src/Core/noyau.json'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($noyau);
        $cle = $noyau['cle_publique'] ?? null;
        self::assertIsString($cle);

        self::assertSame(\SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, \strlen((string) base64_decode($cle, true)));
        self::assertSame('FC75 E868 47DB 17B9 2187 20CE 1EB5 E3A3', SignatureCatalogue::empreinte($cle));
    }
}
