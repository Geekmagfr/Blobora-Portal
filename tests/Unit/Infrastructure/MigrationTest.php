<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Infrastructure;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Infrastructure\Persistence\Migration;

final class MigrationTest extends TestCase
{
    public function testDecoupeLesInstructionsEtIgnoreLesCommentaires(): void
    {
        $fichier = tempnam(sys_get_temp_dir(), 'mig');
        file_put_contents($fichier, "-- commentaire ; ignoré\nCREATE TABLE a (\n  x INT -- inline\n);\n\nINSERT INTO a VALUES (1);\n-- fin\n");

        $instructions = (new Migration('core', '0001', 'essai', $fichier, null))->instructions();
        unlink($fichier);

        self::assertCount(2, $instructions);
        self::assertStringStartsWith('CREATE TABLE a', $instructions[0]);
        self::assertSame('INSERT INTO a VALUES (1)', $instructions[1]);
    }

    public function testLesMigrationsDuNoyauOntUnNomValide(): void
    {
        $fichiers = glob(\dirname(__DIR__, 3).'/migrations/core/*') ?: [];
        self::assertNotEmpty($fichiers);
        foreach ($fichiers as $fichier) {
            self::assertMatchesRegularExpression('/^\d{4}_[a-z0-9_]+\.(sql|php)$/', basename($fichier));
        }
    }
}
