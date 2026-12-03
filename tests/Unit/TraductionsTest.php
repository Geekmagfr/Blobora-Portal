<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit;

use Blobora\Core\Kernel\Traducteur;
use PHPUnit\Framework\TestCase;

/** Chaque clé littérale utilisée dans un gabarit ou une classe existe dans les traductions. */
final class TraductionsTest extends TestCase
{
    public function testLesClesLitteralesExistent(): void
    {
        $racine = \dirname(__DIR__, 2);
        $traducteur = new Traducteur($racine.'/translations', 'fr', Traducteur::dossiersModules($racine.'/src/Modules'));
        $manquantes = [];

        // Gabarits du noyau et de chaque module (src/Modules/<Nom>/templates, ADR 0041).
        $fichiers = new \AppendIterator();
        foreach ([$racine.'/templates', ...(glob($racine.'/src/Modules/*/templates', \GLOB_ONLYDIR) ?: [])] as $dossier) {
            $fichiers->append(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dossier, \FilesystemIterator::SKIP_DOTS)));
        }
        self::assertGreaterThan(100, iterator_count($fichiers), 'gabarits des modules compris');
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
        foreach (\Blobora\Core\Install\Etape::cases() as $etape) {
            self::assertTrue($traducteur->existe('core.installation.etapes.'.$etape->value), $etape->value);
        }
        foreach (\Blobora\Core\Install\StatutEtape::cases() as $statut) {
            self::assertTrue($traducteur->existe('core.installation.etapes.statuts.'.$statut->value), $statut->value);
        }
        foreach (\Blobora\Core\Install\StatutVerification::cases() as $statut) {
            self::assertTrue($traducteur->existe('core.installation.statuts.'.$statut->value), $statut->value);
        }
    }
}
