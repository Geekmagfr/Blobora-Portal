<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MiseAJour;

use Blobora\Core\MiseAJour\Secours;
use PHPUnit\Framework\TestCase;

/**
 * Contrat stable du secours (ADR 0040) : la garde de public/index.php passe AVANT tout chargement
 * du code, et le secours ne dépend d'aucune autre classe (il doit tourner même si le reste est cassé).
 */
final class ContratSecoursTest extends TestCase
{
    public function testLaGardeEstEnTeteDePublicIndex(): void
    {
        $index = (string) file_get_contents(\dirname(__DIR__, 3).'/public/index.php');
        $garde = strpos($index, Secours::CHEMIN);
        $autoload = strpos($index, 'vendor/autoload.php');
        self::assertNotFalse($garde);
        self::assertNotFalse($autoload);
        self::assertLessThan($autoload, $garde, 'garde avant le chargement de Composer');
        self::assertStringContainsString('var/mises-a-jour/en-cours.json', $index);
        self::assertStringContainsString('Secours::executer', $index);
    }

    public function testLeSecoursNeDependDeRien(): void
    {
        $source = (string) file_get_contents((string) (new \ReflectionClass(Secours::class))->getFileName());
        self::assertSame(0, preg_match('/^use\s+Blobora/m', $source), 'aucune autre classe du portail');
        self::assertSame(0, preg_match('/\bnew\s+(?!\\\\?PDO\b|\\\\?RuntimeException\b)[A-Z]/', $source), 'seulement PDO et les exceptions natives');
        self::assertSame(1, preg_match_all('/\brequire\b/', $source), 'un seul require : var/config.php');
    }

    public function testDeplacerVersUneDestinationExistanteEstRefuse(): void
    {
        $dossier = sys_get_temp_dir().'/secours-'.bin2hex(random_bytes(4));
        mkdir($dossier.'/a', 0o777, true);
        mkdir($dossier.'/b', 0o777, true);
        try {
            $this->expectException(\RuntimeException::class);
            Secours::deplacer($dossier.'/a', $dossier.'/b');
        } finally {
            Secours::supprimer($dossier);
        }
    }
}
