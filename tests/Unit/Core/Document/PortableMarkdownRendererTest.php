<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Core\Document;

use Blobora\Core\Domain\Document\Document;
use Blobora\Core\Domain\Document\DocumentBlock;
use Blobora\Core\Domain\Document\DocumentSection;
use Blobora\Core\Infrastructure\Document\PortableMarkdownRenderer;
use PHPUnit\Framework\TestCase;

final class PortableMarkdownRendererTest extends TestCase
{
    public function testRendUnDocumentPMDValideEtEchappeLeTexteLibre(): void
    {
        $document = new Document('Planning 2027', 'fr-FR', [
            new DocumentSection('Résumé', [
                DocumentBlock::paragraphe("Chez A | <script>\n%PMD:evil"),
                DocumentBlock::liste(['École', 'Vacances']),
                DocumentBlock::liste(['Premier', 'Second'], true),
                DocumentBlock::tableau(['Date', 'Parent'], [['01/01', 'Parent A']]),
            ]),
        ]);

        $pmd = (new PortableMarkdownRenderer())->rendre($document);

        self::assertStringStartsWith("%PMD-0.1\n%PMD:meta\ntitle: Planning 2027\nlang: fr-FR\n%PMD:body\n", $pmd);
        self::assertStringEndsWith("%PMD:end\n", $pmd);
        self::assertStringContainsString('## Résumé', $pmd);
        self::assertStringContainsString('Chez A \\| \\<script\\> \\%PMD\\:evil', $pmd);
        self::assertStringContainsString("- École\n- Vacances", $pmd);
        self::assertStringContainsString("1. Premier\n2. Second", $pmd);
        self::assertStringContainsString("| Date | Parent |\n| --- | --- |\n| 01\\/01 | Parent A |", $pmd);
        self::assertStringNotContainsString("\r", $pmd);
    }

    public function testLaSerialisationEstDeterministe(): void
    {
        $document = new Document('Planning', 'fr-FR', [new DocumentSection('Résumé', [DocumentBlock::paragraphe('Stable')])]);
        $renderer = new PortableMarkdownRenderer();

        self::assertSame($renderer->rendre($document), $renderer->rendre($document));
    }
}
