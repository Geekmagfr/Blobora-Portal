<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Infrastructure;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Infrastructure\Fichiers\AssainisseurSvg;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Service\IconesModules;
use PortailAsso\Modules\Stock\Module as ModuleStock;

/** Phase 41 — icônes des modules : assainies avant d'être insérées dans la page (spécification §3.3). */
final class AssainisseurSvgTest extends TestCase
{
    public function testUneIconeEnCouleursEstConservee(): void
    {
        $a = new AssainisseurSvg();
        $svg = $a->assainir('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="48" height="48"><defs><linearGradient id="d"><stop offset="0" stop-color="#1f6b45"/></linearGradient></defs>'
            .'<circle cx="24" cy="24" r="20" fill="url(#d)" stroke="#e0701c" stroke-width="3"/><title>Vélo</title></svg>');
        self::assertNotNull($svg);
        self::assertSame([], $a->retires());
        self::assertStringContainsString('fill="url(#d)"', $svg);
        self::assertStringContainsString('stop-color="#1f6b45"', $svg);
        self::assertStringNotContainsString('width="48"', $svg, 'la page fixe la taille');
    }

    public function testLesElementsDangereuxSontRetires(): void
    {
        $a = new AssainisseurSvg();
        $svg = (string) $a->assainir('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 48 48" onload="alert(1)">'
            .'<script>alert(2)</script><style>*{}</style><foreignObject><div>x</div></foreignObject>'
            .'<a xlink:href="javascript:alert(3)"><rect width="4" height="4"/></a><image href="https://pisteur.example/p.png"/>'
            .'<path d="M0 0" fill="url(https://ext.example/#x)" style="fill:red" onclick="x()"/>texte</svg>');
        foreach (['onload', 'script', 'alert', 'style', 'foreignObject', 'javascript', 'pisteur', 'ext.example', 'onclick', 'texte'] as $interdit) {
            self::assertStringNotContainsString($interdit, $svg, $interdit);
        }
        self::assertStringContainsString('<path d="M0 0"/>', $svg);
        self::assertNotEmpty($a->retires());
    }

    public function testLesEntitesEtLesNonSvgSontRefuses(): void
    {
        $a = new AssainisseurSvg();
        self::assertNull($a->assainir('<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg>&x;</svg>'));
        self::assertNull($a->assainir('<html><body/></html>'));
        self::assertNull($a->assainir('pas du tout du XML'));
    }

    public function testBaliseDuneIconeDeModule(): void
    {
        $icones = new IconesModules(new ModuleRegistry([new ModuleStock()]), \dirname(__DIR__, 3));
        $balise = $icones->balise('stock', 24, 'grande');
        self::assertStringStartsWith('<svg class="icone-module grande" width="24" height="24" aria-hidden="true" focusable="false"', $balise);
        self::assertTrue($icones->existe('core'), 'le noyau a aussi son icône');
        self::assertSame('', $icones->balise('inconnu'));
        self::assertFalse($icones->existe('inconnu'));
    }
}
