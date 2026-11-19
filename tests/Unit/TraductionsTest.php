<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Kernel\Traducteur;

/** Chaque clé littérale utilisée dans un gabarit ou une classe existe dans les traductions. */
final class TraductionsTest extends TestCase
{
    public function testLesClesLitteralesExistent(): void
    {
        $racine = \dirname(__DIR__, 2);
        $traducteur = new Traducteur($racine.'/translations');
        $manquantes = [];

        $fichiers = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine.'/templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($fichiers as $fichier) {
            /** @var \SplFileInfo $fichier */
            preg_match_all("/\\bt\\('([a-z_]+(?:\\.[a-z0-9_]+)+)'/", (string) file_get_contents($fichier->getPathname()), $m);
            foreach ($m[1] as $cle) {
                if (!$traducteur->existe($cle)) {
                    $manquantes[] = $cle.' ('.basename($fichier->getPathname()).')';
                }
            }
        }

        $sources = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine.'/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($sources as $fichier) {
            /** @var \SplFileInfo $fichier */
            preg_match_all("/(?<!'nom' => )'(core\\.(?:installation|erreur|maintenance)\\.[a-z0-9_.]+)'/", (string) file_get_contents($fichier->getPathname()), $m);
            foreach ($m[1] as $cle) {
                if (!str_ends_with($cle, '.') && !$traducteur->existe($cle)) {
                    $manquantes[] = $cle.' ('.basename($fichier->getPathname()).')';
                }
            }
        }

        self::assertSame([], array_values(array_unique($manquantes)));
    }

    public function testLesEtapesEtStatutsOntUnLibelle(): void
    {
        $traducteur = new Traducteur(\dirname(__DIR__, 2).'/translations');
        foreach (\PortailAsso\Core\Install\Etape::cases() as $etape) {
            self::assertTrue($traducteur->existe('core.installation.etapes.'.$etape->value), $etape->value);
        }
        foreach (\PortailAsso\Core\Install\StatutEtape::cases() as $statut) {
            self::assertTrue($traducteur->existe('core.installation.etapes.statuts.'.$statut->value), $statut->value);
        }
        foreach (\PortailAsso\Core\Install\StatutVerification::cases() as $statut) {
            self::assertTrue($traducteur->existe('core.installation.statuts.'.$statut->value), $statut->value);
        }
    }
}
