<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Kernel;

use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Domain\Environnement\ModeEffet;
use Blobora\Core\Kernel\Config;
use Blobora\Core\Kernel\GardeEnvironnement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** docs/specifications/environnements.md §4 à §6 — garde des effets. */
final class GardeEnvironnementTest extends TestCase
{
    /** @param array<string, mixed> $valeurs */
    private static function garde(array $valeurs): GardeEnvironnement
    {
        return GardeEnvironnement::depuisConfig(Config::depuisTableau($valeurs));
    }

    /** @return iterable<string, array{string, array<string, ModeEffet>}> */
    public static function politiques(): iterable
    {
        $tout = static fn (ModeEffet $c, ModeEffet $s, ModeEffet $d, ModeEffet $i): array => [
            Effet::Courriel->value => $c, Effet::ServiceExterne->value => $s, Effet::DocumentOfficiel->value => $d, Effet::IndexationPublique->value => $i,
        ];
        yield 'production' => ['production', $tout(ModeEffet::Reel, ModeEffet::Reel, ModeEffet::Reel, ModeEffet::Reel)];
        yield 'pré-production' => ['preproduction', $tout(ModeEffet::Simule, ModeEffet::Simule, ModeEffet::Simule, ModeEffet::Bloque)];
        yield 'recette' => ['recette', $tout(ModeEffet::Simule, ModeEffet::Simule, ModeEffet::Simule, ModeEffet::Bloque)];
        yield 'qualification' => ['qualification', $tout(ModeEffet::Simule, ModeEffet::Simule, ModeEffet::Simule, ModeEffet::Bloque)];
        yield 'développement' => ['developpement', $tout(ModeEffet::Reel, ModeEffet::Simule, ModeEffet::Simule, ModeEffet::Bloque)];
    }

    /** @param array<string, ModeEffet> $attendus */
    #[DataProvider('politiques')]
    public function testPolitiqueParDefautDeChaqueEnvironnement(string $nom, array $attendus): void
    {
        $garde = self::garde(['environnement' => ['nom' => $nom]]);

        self::assertTrue($garde->declare());
        self::assertSame(EnvironnementPortail::from($nom), $garde->environnement());
        foreach ($attendus as $effet => $mode) {
            self::assertSame($mode, $garde->mode(Effet::from($effet)), $nom.' / '.$effet);
            self::assertSame(ModeEffet::Reel === $mode, $garde->autorise(Effet::from($effet)));
        }
    }

    public function testCleAbsenteSurUnPortailReelVautProductionNonDeclaree(): void
    {
        $garde = self::garde(['app' => ['env' => 'prod']]);

        self::assertSame(EnvironnementPortail::Production, $garde->environnement());
        self::assertFalse($garde->declare());
        self::assertTrue($garde->autorise(Effet::Courriel));
    }

    public function testCleAbsenteEnModeDeveloppementVautDeveloppement(): void
    {
        $garde = self::garde(['app' => ['env' => 'dev']]);

        self::assertSame(EnvironnementPortail::Developpement, $garde->environnement());
        self::assertTrue($garde->declare());
    }

    public function testCleAbsenteEnModeTestGardeLeComportementDeProduction(): void
    {
        $garde = self::garde(['app' => ['env' => 'test']]);

        self::assertSame(EnvironnementPortail::Production, $garde->environnement());
        self::assertTrue($garde->declare());
    }

    public function testVariablesDEnvironnement(): void
    {
        $dossier = sys_get_temp_dir().'/garde-'.bin2hex(random_bytes(4));
        $garde = GardeEnvironnement::depuisConfig(Config::charger($dossier, ['PORTAIL_ENVIRONNEMENT' => 'recette', 'PORTAIL_ENVIRONNEMENT_COURRIEL_CONTROLE' => 'controle@exemple.org']));

        self::assertSame(EnvironnementPortail::Recette, $garde->environnement());
        self::assertSame('controle@exemple.org', $garde->courrielControle());
    }

    /** @return iterable<string, array{string}> */
    public static function nomsInvalides(): iterable
    {
        yield 'accent' => ['développement'];
        yield 'majuscule' => ['Production'];
        yield 'ancien mode' => ['prod'];
        yield 'inconnu' => ['demo'];
    }

    #[DataProvider('nomsInvalides')]
    public function testNomInvalideEmpecheLeDemarrage(string $nom): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Environnement inconnu');

        self::garde(['environnement' => ['nom' => $nom]]);
    }

    public function testSurchargesEtRelachements(): void
    {
        $garde = self::garde(['environnement' => ['nom' => 'recette', 'effets' => ['courriel' => 'reel', 'document_officiel' => 'bloque', 'service_externe' => 'simule']]]);

        self::assertSame(ModeEffet::Reel, $garde->mode(Effet::Courriel));
        self::assertSame(ModeEffet::Bloque, $garde->mode(Effet::DocumentOfficiel));
        // Une surcharge identique au défaut n'en est pas une.
        self::assertSame(['courriel', 'document_officiel'], array_keys($garde->surcharges()));
        self::assertSame([Effet::Courriel], $garde->relachements());
    }

    public function testEnProductionUneSurchargeQuiBloqueNEstPasUnRelachement(): void
    {
        $garde = self::garde(['environnement' => ['nom' => 'production', 'effets' => ['service_externe' => 'bloque']]]);

        self::assertFalse($garde->autorise(Effet::ServiceExterne));
        self::assertSame([], $garde->relachements());
        self::assertFalse($garde->surcharges()['service_externe']['relache']);
    }

    public function testSurchargeInvalideEmpecheLeDemarrage(): void
    {
        $this->expectException(\RuntimeException::class);

        self::garde(['environnement' => ['nom' => 'recette', 'effets' => ['courriel' => 'parfois']]]);
    }

    public function testAdresseDeControleInvalideEmpecheLeDemarrage(): void
    {
        $this->expectException(\RuntimeException::class);

        self::garde(['environnement' => ['nom' => 'recette', 'courriel_controle' => 'pas une adresse']]);
    }

    public function testTracesEnProductionEtPrefixe(): void
    {
        self::assertTrue(self::garde(['app' => ['env' => 'dev'], 'environnement' => ['nom' => 'production']])->tracesEnProduction());
        self::assertFalse(self::garde(['app' => ['env' => 'prod'], 'environnement' => ['nom' => 'production']])->tracesEnProduction());
        self::assertSame('', self::garde(['environnement' => ['nom' => 'production']])->prefixe('Production'));
        self::assertSame('[Recette] ', self::garde(['environnement' => ['nom' => 'recette']])->prefixe('Recette'));
    }
}
