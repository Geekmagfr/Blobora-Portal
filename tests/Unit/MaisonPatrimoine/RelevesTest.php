<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MaisonPatrimoine;

use Blobora\Modules\Maison_patrimoine\Domain\ConsommationJournaliere;
use Blobora\Modules\Maison_patrimoine\Domain\Energie;
use Blobora\Modules\Maison_patrimoine\Domain\Fluide;
use Blobora\Modules\Maison_patrimoine\Domain\ModeReleve;
use Blobora\Modules\Maison_patrimoine\Domain\PeriodesTableau;
use Blobora\Modules\Maison_patrimoine\Domain\Quantite;
use Blobora\Modules\Maison_patrimoine\Domain\Releve;
use PHPUnit\Framework\TestCase;

/** MAI-09 — consommation par jour, index et changement de compteur, valorisation (SPECIFICATION §10.1). */
final class RelevesTest extends TestCase
{
    public function testIndexReparti(): void
    {
        $releves = [new Releve('2026-03-01', 1_000_000), new Releve('2026-03-04', 1_010_000), new Releve('2026-03-05', 1_012_500)];
        $jours = ConsommationJournaliere::parJour(ModeReleve::Index, $releves, '2026-02-28', '2026-03-06');
        self::assertSame(['2026-02-28' => null, '2026-03-01' => null, '2026-03-02' => 3333, '2026-03-03' => 3333, '2026-03-04' => 3334, '2026-03-05' => 2500, '2026-03-06' => null], $jours);
        self::assertSame(12500, array_sum(array_filter($jours, 'is_int')), 'rien ne se perd');
        // Une plage qui coupe un intervalle garde la même répartition.
        self::assertSame(['2026-03-03' => 3333, '2026-03-04' => 3334], ConsommationJournaliere::parJour(ModeReleve::Index, $releves, '2026-03-03', '2026-03-04'));
    }

    public function testChangementDeCompteurEtConsommation(): void
    {
        $releves = [new Releve('2026-03-01', 50_000), new Releve('2026-03-03', 10, true), new Releve('2026-03-04', 2_010)];
        self::assertSame(['2026-03-02' => null, '2026-03-03' => null, '2026-03-04' => 2000], ConsommationJournaliere::parJour(ModeReleve::Index, $releves, '2026-03-02', '2026-03-04'));
        $jour = [new Releve('2026-03-02', 7_500), new Releve('2026-03-04', 0)];
        self::assertSame(['2026-03-02' => 7500, '2026-03-03' => null, '2026-03-04' => 0], ConsommationJournaliere::parJour(ModeReleve::Consommation, $jour, '2026-03-02', '2026-03-04'), 'zéro relevé reste zéro, jour absent reste inconnu');
    }

    public function testControleDesIndex(): void
    {
        $releves = [new Releve('2026-03-01', 1000), new Releve('2026-03-10', 2000)];
        self::assertNull(ConsommationJournaliere::controlerIndex($releves, new Releve('2026-03-05', 1500)));
        self::assertSame('index_inferieur', ConsommationJournaliere::controlerIndex($releves, new Releve('2026-03-05', 900)));
        self::assertSame('index_superieur', ConsommationJournaliere::controlerIndex($releves, new Releve('2026-03-05', 2100)));
        self::assertNull(ConsommationJournaliere::controlerIndex($releves, new Releve('2026-03-12', 5, true)), 'changement de compteur');
        self::assertSame('index_superieur', ConsommationJournaliere::controlerIndex($releves, new Releve('2026-02-01', 1500, true)), 'un changement ne couvre que ce qui le suit');
        self::assertNull(ConsommationJournaliere::controlerIndex([new Releve('2026-03-10', 5, true)], new Releve('2026-03-05', 9000)));
    }

    public function testQuantitesEtValeur(): void
    {
        self::assertSame([12000, 12500, 1234567, 0, null], [Quantite::lire('12'), Quantite::lire('12,5'), Quantite::lire('1 234,567'), Quantite::lire('0'), Quantite::lire('')]);
        foreach (['-1', '1,2345', 'abc', '1234567890'] as $faux) {
            try {
                Quantite::lire($faux);
                self::fail($faux);
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame(["1\u{202F}234,5", '0', '12,345', '1234,5'], [Quantite::afficher(1234500), Quantite::afficher(0), Quantite::afficher(12345), Quantite::saisie(1234500)]);
        self::assertSame([1234567, '1234.567'], [Quantite::depuisBase('1234.567'), Quantite::versBase(1234567)]);
        // 12,5 kWh à 0,2516 € = 3,145 € → 3,15 € ; 1 kWh à 0,13 € = 13 centimes.
        self::assertSame([315, 13, 0], [Quantite::valeur(12500, 25160), Quantite::valeur(1000, 13000), Quantite::valeur(0, 25160)]);
    }

    public function testFluides(): void
    {
        self::assertSame([Energie::Electricite, Energie::Gaz, null, Energie::Eau, Energie::RachatSolaire, null], [Fluide::Electricite->energie('kwh'), Fluide::Gaz->energie('kwh'),
            Fluide::Gaz->energie('m3'), Fluide::Eau->energie('m3'), Fluide::SolaireInjection->energie('kwh'), Fluide::SolaireProduction->energie('kwh')]);
        self::assertSame(['m3', 'kwh'], Fluide::Gaz->unites());
    }

    public function testPeriodesDuTableauDeBord(): void
    {
        self::assertSame(['aujourdhui' => ['2026-03-01', '2026-03-01'], 'hier' => ['2026-02-28', '2026-02-28'], 'mois' => ['2026-03-01', '2026-03-01'], 'an_passe' => ['2025-03-01', '2025-03-01']],
            PeriodesTableau::depuis('2026-03-01'));
        self::assertSame(['2027-02-01', '2027-02-28'], PeriodesTableau::depuis('2028-02-29')['an_passe'], 'ramené au dernier jour de février');
        self::assertSame(31, PeriodesTableau::jours('2026-01-01', '2026-01-31'));
    }
}
