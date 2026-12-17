<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MaisonPatrimoine;

use Blobora\Modules\Maison_patrimoine\Domain\EffetsVolumePrix;
use Blobora\Modules\Maison_patrimoine\Domain\Echeancier;
use Blobora\Modules\Maison_patrimoine\Domain\Energie;
use Blobora\Modules\Maison_patrimoine\Domain\GrilleTarifs;
use Blobora\Modules\Maison_patrimoine\Domain\OptionTarifaire;
use Blobora\Modules\Maison_patrimoine\Domain\Periodicite;
use Blobora\Modules\Maison_patrimoine\Domain\PrixUnitaire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** MAI-06 — échéances des frais fixes, validité des tarifs, effets volume et prix (SPECIFICATION §8). */
final class FraisEtTarifsTest extends TestCase
{
    public function testEcheancesGardentLeQuantiemeFinsDeMoisComprises(): void
    {
        self::assertSame(['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30'], Echeancier::dates('2027-01-31', Periodicite::Mensuelle, null, '2027-01-01', '2027-04-30'));
        self::assertSame(['2028-02-29'], Echeancier::dates('2024-02-29', Periodicite::Annuelle, null, '2028-01-01', '2028-12-31'));
        self::assertSame(['2027-02-28'], Echeancier::dates('2024-02-29', Periodicite::Annuelle, null, '2027-01-01', '2027-12-31'));
        self::assertSame(['2026-11-30', '2027-02-28', '2027-05-31'], Echeancier::dates('2026-08-31', Periodicite::Trimestrielle, null, '2026-09-01', '2027-06-30'));
    }

    public function testBornesPremiereEcheanceEtResiliation(): void
    {
        self::assertSame([], Echeancier::dates('2027-06-15', Periodicite::Mensuelle, null, '2027-01-01', '2027-05-31'), 'avant la première');
        self::assertSame(['2027-01-10', '2027-02-10', '2027-03-10'], Echeancier::dates('2026-01-10', Periodicite::Mensuelle, '2027-03-10', '2027-01-01', '2027-12-31'), 'fin comprise');
        self::assertSame([], Echeancier::dates('2026-01-10', Periodicite::Mensuelle, '2026-12-31', '2027-01-01', '2027-12-31'), 'résilié');
        self::assertCount(6, Echeancier::dates('1990-03-05', Periodicite::Bimestrielle, null, '2027-01-01', '2027-12-31'), 'loin de la première, sans limite de durée');
        self::assertSame(['2027-01-01', '2027-07-01'], Echeancier::dates('2027-01-01', Periodicite::Semestrielle, null, '2027-01-01', '2027-07-01'), 'bornes comprises');
    }

    public function testProchaineEcheance(): void
    {
        self::assertSame('2027-03-31', Echeancier::prochaine('2027-01-31', Periodicite::Mensuelle, null, '2027-03-01'));
        self::assertSame('2027-03-01', Echeancier::prochaine('2027-03-01', Periodicite::Annuelle, null, '2027-03-01'));
        self::assertSame('2027-03-01', Echeancier::prochaine('2027-03-01', Periodicite::Annuelle, null, '2026-01-15'), 'avant la première : la première');
        self::assertNull(Echeancier::prochaine('2026-01-10', Periodicite::Mensuelle, '2027-02-10', '2027-02-11'));
    }

    public function testUnNouveauMontantNeChangeAucunTotalPasse(): void
    {
        $montants = [['date_effet' => '2026-01-15', 'centimes' => 3_000]];
        $avant = [
            Echeancier::total('2026-01-15', Periodicite::Mensuelle, null, $montants, '2026-01-01', '2026-12-31'),
            Echeancier::total('2026-01-15', Periodicite::Mensuelle, null, $montants, '2027-01-01', '2027-06-30'),
        ];
        self::assertSame([36_000, 18_000], $avant);
        $montants[] = ['date_effet' => '2027-04-01', 'centimes' => 3_250];
        self::assertSame(36_000, Echeancier::total('2026-01-15', Periodicite::Mensuelle, null, $montants, '2026-01-01', '2026-12-31'), 'année passée inchangée');
        self::assertSame(3 * 3_000 + 3 * 3_250, Echeancier::total('2026-01-15', Periodicite::Mensuelle, null, $montants, '2027-01-01', '2027-06-30'));
        self::assertSame(3_250, Echeancier::montantA($montants, '2027-04-01'), 'date d\'effet comprise');
        self::assertSame(3_000, Echeancier::montantA($montants, '2027-03-31'));
        self::assertNull(Echeancier::montantA($montants, '2025-12-31'));
        self::assertSame([['date' => '2027-03-15', 'centimes' => 3_000], ['date' => '2027-04-15', 'centimes' => 3_250]],
            Echeancier::echeances('2026-01-15', Periodicite::Mensuelle, null, $montants, '2027-03-01', '2027-04-30'));
    }

    public function testUnTarifCourtJusquAuSuivantSansTrouNiChevauchement(): void
    {
        $t = static fn (string $energie, string $option, string $effet): array => ['energie' => $energie, 'option_tarifaire' => $option, 'date_effet' => $effet];
        $tarifs = [
            $t('electricite', 'heures_creuses', '2026-02-01'), $t('gaz', 'base', '2026-01-01'), $t('electricite', 'heures_creuses', '2027-02-01'),
            $t('electricite', 'heures_pleines', '2026-02-01'), $t('electricite', 'heures_creuses', '2026-08-01'),
        ];
        $periodes = GrilleTarifs::periodes($tarifs);
        self::assertSame([
            ['electricite', 'heures_pleines', '2026-02-01', null],
            ['electricite', 'heures_creuses', '2027-02-01', null],
            ['electricite', 'heures_creuses', '2026-08-01', '2027-01-31'],
            ['electricite', 'heures_creuses', '2026-02-01', '2026-07-31'],
            ['gaz', 'base', '2026-01-01', null],
        ], array_map(static fn (array $p): array => [$p['energie'], $p['option_tarifaire'], $p['date_effet'], $p['jusqu_au']], $periodes));
        foreach (['2026-07-31' => '2026-02-01', '2026-08-01' => '2026-08-01', '2027-01-31' => '2026-08-01', '2027-02-01' => '2027-02-01', '2099-01-01' => '2027-02-01'] as $date => $effet) {
            self::assertSame($effet, GrilleTarifs::enVigueur($tarifs, Energie::Electricite, OptionTarifaire::HeuresCreuses, $date)['date_effet'] ?? null, $date);
        }
        self::assertNull(GrilleTarifs::enVigueur($tarifs, Energie::Electricite, OptionTarifaire::HeuresCreuses, '2026-01-31'));
        self::assertNull(GrilleTarifs::enVigueur($tarifs, Energie::Eau, OptionTarifaire::Base, '2027-01-01'));
        self::assertSame([OptionTarifaire::Base], Energie::Gaz->options());
        self::assertSame('m3', Energie::Eau->unite());
    }

    /** @return list<array{int, int, int, int}> */
    public static function periodes(): array
    {
        return [
            [120_000, 6_000, 138_000, 6_300],
            [100_000, 3, 100_001, 7],
            [99_999, 7, 50_000, 2],
            [12_345, 1_001, 12_345, 1_001],
            [0, 10, 5_000, 20],
            [90_000, 4_500, 0, 0],
            [1_000_000_000, 999_999_999, 999_999_999, 1_000_000_000],
        ];
    }

    #[DataProvider('periodes')]
    public function testEffetVolumePlusEffetPrixEgaleEcartAuCentime(int $d0, int $v0, int $d1, int $v1): void
    {
        $e = EffetsVolumePrix::calculer($d0, $v0, $d1, $v1);
        self::assertSame($d1 - $d0, $e->ecart);
        self::assertSame($e->ecart, $e->effetVolume + $e->effetPrix);
        // Chaque effet reste à moins d'un centime de sa définition exacte.
        self::assertLessThanOrEqual(0.5, abs($e->effetVolume - ($v1 - $v0) * $d0 / $v0));
        self::assertLessThanOrEqual(0.5 + 1e-6, abs($e->effetPrix - ($d1 / max($v1, 1) - $d0 / $v0) * $v1));
    }

    public function testExempleDeLaSpecification(): void
    {
        // 6 000 kWh à 0,20 € puis 6 300 kWh à 0,22 € : +60 € de volume, +126 € de prix.
        $e = EffetsVolumePrix::calculer(120_000, 6_000, 138_600, 6_300);
        self::assertSame([18_600, 6_000, 12_600], [$e->ecart, $e->effetVolume, $e->effetPrix]);
        $this->expectException(\InvalidArgumentException::class);
        EffetsVolumePrix::calculer(1_000, 0, 2_000, 10);
    }

    public function testPrixUnitaire(): void
    {
        self::assertSame(25_160, PrixUnitaire::lire('0,2516'));
        self::assertSame(25_160, PrixUnitaire::lire(' 0.25160 € '));
        self::assertSame(400_000, PrixUnitaire::lire('4'));
        self::assertNull(PrixUnitaire::lire(''));
        self::assertSame('0.25160', PrixUnitaire::versBase(25_160));
        self::assertSame(25_160, PrixUnitaire::depuisBase('0.25160'));
        self::assertSame('0,2516', PrixUnitaire::saisie(25_160));
        self::assertSame('4,00', PrixUnitaire::saisie(400_000));
        self::assertSame('0,00001', PrixUnitaire::saisie(1));
        foreach (['0', '-1', '0,123456', 'abc', '1,2,3'] as $faux) {
            try {
                PrixUnitaire::lire($faux);
                self::fail($faux);
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
