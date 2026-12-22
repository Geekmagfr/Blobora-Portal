<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Core\Document;

use Blobora\Core\Domain\Document\Document;
use Blobora\Core\Domain\Document\DocumentBlock;
use Blobora\Core\Domain\Document\DocumentSection;
use PHPUnit\Framework\TestCase;

final class DocumentTest extends TestCase
{
    public function testConstruitUnDocumentComposeDeBlocsTypes(): void
    {
        $document = new Document('Planning 2027', 'fr-FR', [
            new DocumentSection('Résumé', [
                DocumentBlock::paragraphe('Jours chez chaque parent.'),
                DocumentBlock::tableau(['Parent', 'Nuits'], [['A', '183'], ['B', '182']]),
            ]),
        ]);

        self::assertSame('Planning 2027', $document->titre);
        self::assertSame('fr-FR', $document->langue);
        self::assertCount(2, $document->sections[0]->blocs);
    }

    public function testRefuseLesLignesDeTableauDeLongueurDifferente(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DocumentBlock::tableau(['Parent', 'Nuits'], [['A']]);
    }

    public function testRefuseUneLangueQuiNestPasUnTagBcp47Simple(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Document('Planning 2027', '<script>', [new DocumentSection('Résumé', [DocumentBlock::paragraphe('Texte')])]);
    }
}
