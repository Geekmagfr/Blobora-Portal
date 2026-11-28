<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Infrastructure\Catalogue;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Infrastructure\Catalogue\SignatureCatalogue;

/** Phase 41 — clés et signature du catalogue des versions (ADR 0037, bin/catalogue). */
final class SignatureCatalogueTest extends TestCase
{
    private const PHRASE = 'une phrase secrète de démonstration';

    public function testSignerPuisVerifier(): void
    {
        $paire = SignatureCatalogue::generer(self::PHRASE);
        $catalogue = "{\"format\":1,\"sequence\":3}\n";
        $signature = SignatureCatalogue::signer($catalogue, $paire['fichier'], self::PHRASE);

        self::assertTrue(SignatureCatalogue::verifier($catalogue, $signature, $paire['cle_publique']));
        self::assertTrue(SignatureCatalogue::verifier($catalogue, $signature."\n", $paire['cle_publique']), 'retour à la ligne final toléré');
        self::assertFalse(SignatureCatalogue::verifier(str_replace('3', '4', $catalogue), $signature, $paire['cle_publique']), 'un octet changé');
        self::assertFalse(SignatureCatalogue::verifier($catalogue, $signature, SignatureCatalogue::generer(self::PHRASE)['cle_publique']), 'une autre clé');
        self::assertFalse(SignatureCatalogue::verifier($catalogue, 'pas une signature', $paire['cle_publique']));
        self::assertSame($paire['cle_publique'], SignatureCatalogue::clePubliqueDuFichier($paire['fichier']));
        self::assertMatchesRegularExpression('/^([0-9A-F]{4} ){7}[0-9A-F]{4}$/', SignatureCatalogue::empreinte($paire['cle_publique']));
    }

    public function testLaClePriveeEstChiffree(): void
    {
        $paire = SignatureCatalogue::generer(self::PHRASE);
        $fichier = json_decode($paire['fichier'], true);
        self::assertIsArray($fichier);
        self::assertSame(['format', 'algorithme', 'usage', 'cle_publique', 'sel', 'nonce', 'cle_privee_chiffree', 'cree_le'], array_keys($fichier));
        // Clé secrète Ed25519 : 64 octets ; chiffrée avec son code d'authentification : 80.
        self::assertSame(80, \strlen((string) base64_decode((string) $fichier['cle_privee_chiffree'], true)));

        $this->expectExceptionMessage('Phrase secrète incorrecte');
        SignatureCatalogue::signer('x', $paire['fichier'], 'une autre phrase secrète');
    }

    public function testPhraseTropCourte(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SignatureCatalogue::generer('court');
    }

    public function testFichierDeCleInvalide(): void
    {
        $this->expectExceptionMessage('format inconnu');
        SignatureCatalogue::signer('x', '{"format": 9}', self::PHRASE);
    }
}
