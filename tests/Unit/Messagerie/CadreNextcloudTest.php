<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Messagerie;

use PHPUnit\Framework\TestCase;
use PortailAsso\Modules\Messagerie\Talk\CadreNextcloud;

/** Talk affiché dans le portail (phase 30, ADR 0028) : adresse du cadre et lecture de la politique de Nextcloud. */
final class CadreNextcloudTest extends TestCase
{
    private const PORTAIL = 'https://leognanentransition.lestransitionneurs.fr';

    public function testAdresseDuCadre(): void
    {
        self::assertSame('https://fichiers.lestransitionneurs.fr/index.php/apps/spreed', CadreNextcloud::adresse('https://fichiers.lestransitionneurs.fr/', null));
        self::assertSame('https://n.fr/nc/index.php/apps/user_oidc/login/2?redirectUrl=%2Findex.php%2Fapps%2Fspreed', CadreNextcloud::adresse('https://n.fr/nc', 2));
        self::assertSame('https://fichiers.lestransitionneurs.fr', CadreNextcloud::origine('https://Fichiers.lestransitionneurs.fr/nextcloud'));
        self::assertSame('http://127.0.0.1:8080', CadreNextcloud::origine('http://127.0.0.1:8080/'));
        self::assertNull(CadreNextcloud::origine('javascript:alert(1)'));
    }

    public function testLitLaPolitiqueDeNextcloud(): void
    {
        $lire = static fn (array $entetes): bool => CadreNextcloud::encadrable($entetes, self::PORTAIL)['autorise'];

        self::assertFalse($lire(['content-security-policy' => "default-src 'self'; frame-ancestors 'self'", 'x-frame-options' => 'SAMEORIGIN']), 'Nextcloud tel qu\'installé');
        self::assertTrue($lire(['content-security-policy' => "default-src 'self'; frame-ancestors 'self' ".self::PORTAIL, 'x-frame-options' => 'SAMEORIGIN']), 'CSP cite le portail : X-Frame-Options ignoré');
        self::assertTrue($lire(['content-security-policy' => "frame-ancestors 'self' https://*.lestransitionneurs.fr"]), 'joker de sous-domaine');
        self::assertFalse($lire(['content-security-policy' => 'frame-ancestors https://*.lestransitionneurs.fr.evil.com']));
        self::assertFalse($lire(['content-security-policy' => "frame-ancestors 'self' ".self::PORTAIL.", frame-ancestors 'self'"]), 'deux CSP : les deux doivent autoriser');
        self::assertFalse($lire(['x-frame-options' => 'SAMEORIGIN']), 'sans CSP, X-Frame-Options décide');
        self::assertTrue($lire([]), 'aucune protection');
        self::assertFalse($lire(['content-security-policy' => "frame-ancestors 'none'"]));
    }
}
