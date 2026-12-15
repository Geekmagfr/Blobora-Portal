<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Modules\Cloud;

use Blobora\Modules\Cloud\Domain\GalerieWidgets;
use PHPUnit\Framework\TestCase;

/** CLD-25 — galerie des widgets en mode démo : présentation des widgets. */
final class GalerieWidgetsTest extends TestCase
{
    private const RACINE = __DIR__.'/../../../..';

    public function testLaGalerieReprendLesOnzeWidgetsDuSelecteurDansLeurOrdre(): void
    {
        self::assertSame(['speed', 'rpm', 'fuel', 'temperature', 'odometer', 'trip', 'vehicle', 'brand', 'carModel', 'oel', 'vumeter'], GalerieWidgets::types());
        self::assertSame(['vehicle' => 6, 'identity' => 3, 'audio' => 2], GalerieWidgets::categories(), 'la catégorie Divers, vide, n’est pas proposée');
    }

    public function testChaqueWidgetAAuMoinsUnGesteConnu(): void
    {
        foreach (GalerieWidgets::widgets() as $widget) {
            self::assertContains($widget['categorie'], GalerieWidgets::CATEGORIES);
            self::assertNotSame([], $widget['gestes'], $widget['type']);
            foreach ($widget['gestes'] as $geste) {
                self::assertSame(GalerieWidgets::GESTES[$geste['code']], $geste['nature']);
            }
        }
    }

    public function testGestesReelsDeLaMaquette(): void
    {
        $gestes = array_column(GalerieWidgets::widgets(), 'gestes', 'type');
        $codes = static fn (string $type): array => array_column($gestes[$type], 'code');
        self::assertSame(['toucher_figer', 'double_deplacement', 'glisser_tourner'], $codes('carModel'), 'la Voiture ne se déplace pas par maintien');
        self::assertSame(['toucher_logo', 'maintien_deplacer'], $codes('brand'), 'toucher choisit le logo, maintenir déplace');
        self::assertSame(['toucher_clip', 'double_choisir', 'maintien_deplacer'], $codes('oel'));
        self::assertSame(['toucher_stereo', 'maintien_deplacer'], $codes('vumeter'));
    }

    public function testLesCyclesDeDemoDeclarentLesMemesTypesDansLeMemeOrdre(): void
    {
        $script = (string) file_get_contents(self::RACINE.'/public/assets/js/cloud/demo-widgets.js');
        preg_match_all("/\\{ type: '([a-zA-Z]+)', categorie: '([a-z]+)' \\}/", $script, $trouves);
        self::assertSame(GalerieWidgets::types(), $trouves[1]);
        self::assertSame(array_column(GalerieWidgets::widgets(), 'categorie'), $trouves[2]);
    }

    public function testChaqueWidgetASesTextesEtSesVignettes(): void
    {
        /** @var array<string, mixed> $traductions */
        $traductions = require self::RACINE.'/src/Modules/Cloud/translations/fr/cloud.php';
        $galerie = $traductions['galerie'];
        foreach (GalerieWidgets::widgets() as $widget) {
            $type = $widget['type'];
            foreach (['nom', 'fonction', 'alt'] as $champ) {
                self::assertNotSame('', $galerie['widgets'][$type][$champ] ?? '', "$type.$champ");
            }
            foreach ($widget['gestes'] as $geste) {
                self::assertArrayHasKey($geste['code'], $galerie['geste']);
                self::assertArrayHasKey($geste['nature'], $galerie['nature']);
                self::assertArrayHasKey($geste['nature'], $galerie['touche']);
            }
            foreach (['', '-fixe'] as $suffixe) {
                $fichier = self::RACINE."/public/assets/cloud/vitrine/$type$suffixe.webp";
                self::assertFileExists($fichier);
                self::assertLessThanOrEqual(300 * 1024, filesize($fichier), "$type$suffixe.webp dépasse 300 Ko");
                self::assertSame('image/webp', (new \finfo(\FILEINFO_MIME_TYPE))->file($fichier));
            }
        }
        foreach (array_keys(GalerieWidgets::categories()) as $categorie) {
            self::assertArrayHasKey($categorie, $galerie['categories']);
        }
        self::assertFileExists(self::RACINE.'/public/assets/cloud/vitrine/logo-neutre.svg');
    }

    public function testLeModeVitrineIsoleLeStockageAvantToutAutreScript(): void
    {
        $page = (string) file_get_contents(self::RACINE.'/public/assets/cloud/launcher-prototype/index.html');
        $isolement = strpos($page, "Object.defineProperty(window, 'localStorage'");
        self::assertNotFalse($isolement);
        foreach (['<script src=', '<link rel="stylesheet" href="pioneer-oel.css">'] as $suivant) {
            self::assertLessThan(strpos($page, $suivant), $isolement, 'le stockage est remplacé avant les autres scripts');
        }
        self::assertStringContainsString("'blobora.cloud.simulator.snapshot', 'blobora.launcher.dashboardLayout'", $page, 'snapshot et disposition réels ignorés');
        self::assertStringContainsString('const saveLayout = () => { if (VITRINE !== null) return;', $page);
        self::assertStringContainsString('event.source === window.parent && packet?.type === packetType && packet.protocolVersion === 1 && packet.demo === true', $page);
        self::assertStringContainsString("if (event.target.closest?.('input[type=\"file\"]')) event.preventDefault();", $page, 'aucun sélecteur de fichier en vitrine');
    }
}
