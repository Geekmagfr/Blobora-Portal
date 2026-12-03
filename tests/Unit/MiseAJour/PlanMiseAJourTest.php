<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MiseAJour;

use Blobora\Core\Domain\MiseAJour\PlanMiseAJour;
use PHPUnit\Framework\TestCase;

/** Plan et compatibilité (docs/specifications/mises-a-jour.md §10, §11.1). */
final class PlanMiseAJourTest extends TestCase
{
    /**
     * @param array<string, string> $dependances
     *
     * @return array{version: string, noyau: ?string, installable: bool, officiel: bool, dependances: array<string, string>}
     */
    private static function annonce(string $version, ?string $noyau = null, array $dependances = [], bool $installable = true): array
    {
        return ['version' => $version, 'noyau' => $noyau, 'installable' => $installable, 'officiel' => true, 'dependances' => $dependances];
    }

    /** @return array<string, array{version: string, actif: bool, noyau: ?string}> */
    private static function installes(): array
    {
        return [
            'core' => ['version' => '1.20.0', 'actif' => true, 'noyau' => null],
            'stock' => ['version' => '1.10.0', 'actif' => true, 'noyau' => '>=1.18 <2'],
            'caisse' => ['version' => '1.7.0', 'actif' => true, 'noyau' => '>=1.18 <2'],
            'aide' => ['version' => '1.5.0', 'actif' => false, 'noyau' => '>=1.18 <2'],
        ];
    }

    public function testUnModuleSeul(): void
    {
        $plan = PlanMiseAJour::calculer(self::installes(), ['stock' => self::annonce('1.11.0', '>=1.18 <2')], ['stock']);
        self::assertSame(['stock' => ['avant' => '1.10.0', 'apres' => '1.11.0', 'raison' => 'demande']], $plan['composants']);
        self::assertSame([], $plan['bloquants']);
    }

    public function testUnModuleQuiDemandeUnPortailPlusRecentLAjoute(): void
    {
        $plan = PlanMiseAJour::calculer(self::installes(), [
            'core' => self::annonce('1.21.0'),
            'stock' => self::annonce('1.11.0', '>=1.21 <2'),
        ], ['stock']);
        self::assertSame(['core', 'stock'], array_keys($plan['composants']), 'portail d\'abord');
        self::assertSame('compatibilite', $plan['composants']['core']['raison']);
    }

    public function testLePortailEntraineLesModulesActifsIncompatibles(): void
    {
        $plan = PlanMiseAJour::calculer(self::installes(), [
            'core' => self::annonce('2.0.0'),
            'stock' => self::annonce('2.0.0', '>=2.0 <3'),
            'caisse' => self::annonce('1.8.0', '>=2.0 <3'),
        ], ['core']);
        self::assertSame(['core', 'caisse', 'stock'], array_keys($plan['composants']));
        self::assertSame('compatibilite', $plan['composants']['stock']['raison']);
        self::assertSame([], $plan['bloquants']);
        self::assertSame(['aide'], $plan['incompatibles'], 'module inactif sans version compatible : signalé, pas bloquant');
    }

    public function testBloqueSiUnModuleActifNaPasDeVersionCompatible(): void
    {
        $plan = PlanMiseAJour::calculer(self::installes(), [
            'core' => self::annonce('2.0.0'),
            'stock' => self::annonce('2.0.0', '>=2.0 <3'),
            'caisse' => self::annonce('1.7.0', '>=1.18 <2'),
        ], ['core']);
        self::assertSame([['cle' => 'module_incompatible', 'parametres' => ['module' => 'caisse', 'version' => '1.7.0', 'noyau' => '2.0.0']]], $plan['bloquants']);
    }

    public function testInstallerAjouteLesDependancesManquantes(): void
    {
        $installes = self::installes();
        unset($installes['caisse']);
        $plan = PlanMiseAJour::calculer($installes, [
            'adherents' => self::annonce('1.6.0', '>=1.18 <2', ['caisse' => '>=1.7']),
            'caisse' => self::annonce('1.7.0', '>=1.18 <2'),
        ], ['adherents']);
        self::assertSame(['adherents' => ['avant' => null, 'apres' => '1.6.0', 'raison' => 'demande'], 'caisse' => ['avant' => null, 'apres' => '1.7.0', 'raison' => 'dependance']], $plan['composants']);
    }

    public function testRefus(): void
    {
        $catalogue = ['stock' => self::annonce('1.10.0'), 'caisse' => self::annonce('1.8.0', null, [], false), 'tiers' => ['officiel' => false] + self::annonce('1.0.0')];
        $plan = PlanMiseAJour::calculer(self::installes(), $catalogue, ['stock', 'caisse', 'tiers', 'inconnu']);
        self::assertSame([], $plan['composants']);
        self::assertSame(['a_jour', 'non_installable', 'absent', 'absent'], array_column($plan['bloquants'], 'cle'));
    }

    public function testJamaisDeRetrogradation(): void
    {
        $plan = PlanMiseAJour::calculer(self::installes(), ['core' => self::annonce('1.19.0')], ['core']);
        self::assertSame([], $plan['composants']);
    }
}
