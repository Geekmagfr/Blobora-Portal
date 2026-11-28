<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Kernel;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Kernel\Module\LecteurVersions;
use PortailAsso\Core\Kernel\Module\ManifesteInvalide;

/** Phase 44 — notes de version propres à chaque module (versions.json, spécification §6.1). */
final class LecteurVersionsTest extends TestCase
{
    public function testNotesValides(): void
    {
        $notes = LecteurVersions::lire('[{"version":"1.2.0","date":"2026-11-28","notes":" Page Modules. "},{"version":"1.1.10","date":"2024-02-29","notes":"x"}]', 'essai');
        self::assertSame(['version' => '1.2.0', 'date' => '2026-11-28', 'notes' => 'Page Modules.'], $notes[0]);
        self::assertSame([], LecteurVersions::dansDossier(sys_get_temp_dir().'/inexistant-'.bin2hex(random_bytes(3))), 'pas de fichier : pas de notes');
    }

    public function testErreursReunies(): void
    {
        try {
            LecteurVersions::lire('[{"version":"1.0.0","date":"2026-11-31","notes":"a"},{"version":"1.1.0","date":"2026-11-01","notes":"deux\nlignes"},{"version":"v2","date":"2026-11-01","notes":"b"},{"version":"0.1.0","date":"2026-11-01","notes":"c","auteur":"x"}]', 'essai');
            self::fail('notes invalides acceptées');
        } catch (ManifesteInvalide $e) {
            $texte = implode("\n", $e->erreurs);
            foreach (['version 1.0.0 : date AAAA-MM-JJ', 'version 1.1.0 : note d\'une ligne', 'version 1.1.0 : les entrées vont de la plus récente', 'entrée 3 : version SemVer', 'entrée 4 : objet'] as $attendu) {
                self::assertStringContainsString($attendu, $texte);
            }
        }
    }

    public function testChaqueModuleOfficielTientSesNotesAJour(): void
    {
        foreach (glob(\dirname(__DIR__, 3).'/src/Modules/*/module.json') ?: [] as $fichier) {
            $manifeste = json_decode((string) file_get_contents($fichier), true);
            $notes = LecteurVersions::dansDossier(\dirname($fichier));
            self::assertNotSame([], $notes, $fichier);
            self::assertSame($manifeste['version'], $notes[0]['version'], 'première entrée = version du module : '.$fichier);
        }
    }
}
