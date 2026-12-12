<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\CoffreJouets;

use Blobora\Modules\Coffre_jouets\Domain\CodePublic;
use Blobora\Modules\Coffre_jouets\Domain\DateObtention;
use Blobora\Modules\Coffre_jouets\Domain\Ecart;
use Blobora\Modules\Coffre_jouets\Domain\FicheACompleter;
use Blobora\Modules\Coffre_jouets\Domain\Montant;
use Blobora\Modules\Coffre_jouets\Domain\Palette;
use Blobora\Modules\Coffre_jouets\Domain\Repartition;
use Blobora\Modules\Coffre_jouets\Domain\StatutJouet;
use Blobora\Modules\Coffre_jouets\Domain\TypeSortie;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** JOU-02 — règles métier du Coffre à jouets (modules/coffre_jouets/SPECIFICATION.md §4, §5). */
final class DomaineTest extends TestCase
{
    public function testTroisProchesA60EurosDonnentTroisPartsDe20(): void
    {
        self::assertSame([2000, 2000, 2000], Repartition::egale(6000, 3));
        self::assertSame([3334, 3333, 3333], Repartition::egale(10000, 3), 'le centime restant va au premier');
        self::assertSame([], Repartition::egale(1000, 0));
        self::assertTrue(Repartition::valide([3000, 2000, 1000], 6000));
        self::assertFalse(Repartition::valide([3000, 2000, 999], 6000));
        self::assertFalse(Repartition::valide([7000, -1000], 6000));
    }

    public function testLEcartNExisteQueSiLesDeuxPrixExistent(): void
    {
        self::assertNull(Ecart::calculer(null, 1000));
        self::assertNull(Ecart::calculer(1000, null));
        self::assertSame(['montant' => 2000, 'pourcentage' => 25], Ecart::calculer(7990 + 10, 6000));
        self::assertSame(['montant' => -500, 'pourcentage' => -10], Ecart::calculer(5000, 5500));
        self::assertSame(['montant' => -100, 'pourcentage' => null], Ecart::calculer(0, 100));
    }

    /** @return iterable<array{string, ?int}> */
    public static function montants(): iterable
    {
        yield ['', null];
        yield ['12', 1200];
        yield ['12,5', 1250];
        yield ['24,90', 2490];
        yield ['1 234,56', 123456];
        yield ['12.50 €', 1250];
        yield ['0', 0];
    }

    #[DataProvider('montants')]
    public function testMontantLuEnCentimes(string $saisie, ?int $attendu): void
    {
        self::assertSame($attendu, Montant::lire($saisie));
    }

    public function testMontantInvalideRefuse(): void
    {
        foreach (['-3', '12,345', 'douze', '1e3', '99999999999'] as $saisie) {
            try {
                Montant::lire($saisie);
                self::fail($saisie.' accepté');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame('12.50', Montant::versBase(1250));
        self::assertSame(1250, Montant::depuisBase('12.50'));
        self::assertNull(Montant::depuisBase(null));
        self::assertSame('24,90', Montant::saisie(2490));
    }

    public function testDateDObtentionAvecSaPrecision(): void
    {
        $jour = new \DateTimeImmutable('2026-12-12');
        self::assertSame(['date' => '2025-12-24', 'precision' => 'jour'], DateObtention::lire('2025-12-24', $jour));
        self::assertSame(['date' => '2025-12-01', 'precision' => 'mois'], DateObtention::lire('2025-12', $jour));
        self::assertSame(['date' => '2024-01-01', 'precision' => 'annee'], DateObtention::lire('2024', $jour));
        self::assertSame(['date' => '2026-12-01', 'precision' => 'mois'], DateObtention::lire('2026-12', $jour), 'le mois en cours est accepté');
        self::assertNull(DateObtention::lire(' ', $jour));
        self::assertSame('2025-12', DateObtention::saisie('2025-12-01', 'mois'));
        self::assertSame('2024', DateObtention::saisie('2024-01-01', 'annee'));
        foreach (['2026-12-13', '2027', '1899', '2025-13', '2025-02-30', '24/12/2025'] as $saisie) {
            try {
                DateObtention::lire($saisie, $jour);
                self::fail($saisie.' acceptée');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testStatutCalculeJamaisSaisi(): void
    {
        self::assertSame(StatutJouet::EnPossession, StatutJouet::calculer(false, null, false));
        self::assertSame(StatutJouet::Prete, StatutJouet::calculer(false, null, true));
        self::assertSame(StatutJouet::Vendu, StatutJouet::calculer(false, TypeSortie::Vendu, false));
        self::assertSame(StatutJouet::Corbeille, StatutJouet::calculer(true, null, true));
        self::assertTrue(StatutJouet::Donne->estSorti());
        self::assertFalse(StatutJouet::Prete->estSorti());
    }

    public function testFicheACompleter(): void
    {
        self::assertTrue(FicheACompleter::estACompleter(false, false, false, false));
        self::assertFalse(FicheACompleter::estACompleter(false, false, false, true), 'une seule information suffit');
        self::assertFalse(FicheACompleter::estACompleter(true, true, true, true));
    }

    public function testCodePublicEtPalette(): void
    {
        $code = CodePublic::generer();
        self::assertTrue(CodePublic::valide($code));
        self::assertNotSame($code, CodePublic::generer());
        self::assertFalse(CodePublic::valide('abc'));
        foreach (Palette::COULEURS as $couleur) {
            self::assertGreaterThanOrEqual(4.5, Palette::contrasteAvecBlanc($couleur), $couleur.' : contraste insuffisant');
        }
        self::assertFalse(Palette::valide('#ffffff'));
        self::assertNotContains(Palette::suggerer([Palette::COULEURS[0]]), [Palette::COULEURS[0]]);
    }
}
