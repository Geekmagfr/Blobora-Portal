<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Infrastructure\Export\Csv;

final class CsvTest extends TestCase
{
    public function testEchappementEtSeparateur(): void
    {
        $csv = new Csv(';');
        self::assertSame("VELO-000001;\"Vélo \"\"cargo\"\"\";;12\r\n", $csv->ligne(['VELO-000001', 'Vélo "cargo"', null, 12]));
        self::assertSame("\"a;b\";\"ligne 1\nligne 2\"\r\n", $csv->ligne(['a;b', "ligne 1\nligne 2"]));
        self::assertSame("a\tb\r\n", (new Csv("\t"))->ligne(['a', 'b']));
        self::assertSame('180,50', $csv->montant('180.50'));
        self::assertSame('180.50', (new Csv(','))->montant('180.50'));
        self::assertSame('', $csv->montant(null));
    }

    public function testInjectionDeFormuleNeutralisee(): void
    {
        $csv = new Csv(';');
        foreach (['=HYPERLINK("http://x")', '+1', '-2+3', '@SUM(A1)'] as $formule) {
            self::assertStringStartsWith("'", ltrim($csv->ligne([$formule]), '"'), $formule);
        }
        self::assertSame("Vélo\r\n", $csv->ligne(['Vélo']));
        self::assertSame(';', Csv::depuisReglage('inconnu')->ligne(['a', 'b'])[1]);
        $this->expectException(\InvalidArgumentException::class);
        new Csv('|');
    }
}
