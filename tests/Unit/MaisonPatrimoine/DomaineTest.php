<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MaisonPatrimoine;

use Blobora\Modules\Maison_patrimoine\Domain\Cadrage;
use Blobora\Modules\Maison_patrimoine\Domain\CodePublic;
use Blobora\Modules\Maison_patrimoine\Domain\Dates;
use Blobora\Modules\Maison_patrimoine\Domain\EtatJalon;
use Blobora\Modules\Maison_patrimoine\Domain\ModeleChantier;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\NatureLigne;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** MAI-02 — règles du module Maison & Patrimoine hors calcul des coûts. */
final class DomaineTest extends TestCase
{
    private const JOUR = '2026-12-17';

    /** @return list<array{EtatJalon, ?string, ?string, ?string}> */
    public static function jalons(): array
    {
        return [
            [EtatJalon::AVenir, null, null, null],
            [EtatJalon::AVenir, '2026-12-17', null, null],
            [EtatJalon::EnRetard, '2026-12-16', null, null],
            [EtatJalon::EnRetard, '2026-12-16', '2026-12-01', null],
            [EtatJalon::EnCours, '2026-12-17', '2026-12-01', null],
            [EtatJalon::EnCours, null, '2026-12-01', null],
            [EtatJalon::Termine, '2026-12-01', '2026-12-01', '2026-12-10'],
            [EtatJalon::Termine, null, null, '2026-12-10'],
        ];
    }

    #[DataProvider('jalons')]
    public function testEtatDUnJalon(EtatJalon $attendu, ?string $prevue, ?string $debut, ?string $fin): void
    {
        self::assertSame($attendu, EtatJalon::calculer($prevue, $debut, $fin, self::JOUR));
    }

    public function testJalonProcheDansLesSeptJours(): void
    {
        $jour = new \DateTimeImmutable(self::JOUR);
        self::assertTrue(EtatJalon::estProche('2026-12-17', null, $jour));
        self::assertTrue(EtatJalon::estProche('2026-12-24', null, $jour));
        self::assertFalse(EtatJalon::estProche('2026-12-25', null, $jour));
        self::assertFalse(EtatJalon::estProche('2026-12-16', null, $jour), 'en retard, pas proche');
        self::assertFalse(EtatJalon::estProche('2026-12-20', '2026-12-17', $jour));
        self::assertFalse(EtatJalon::estProche(null, null, $jour));
    }

    public function testMontantsExactsAuCentime(): void
    {
        self::assertSame(123456, Montant::lire(' 1 234,56 € '));
        self::assertSame(1250, Montant::lire('12.5'));
        self::assertNull(Montant::lire(''));
        self::assertSame(Montant::MAXIMUM, Montant::lire('99999999,99'));
        self::assertSame(99999999_99, Montant::depuisBase('99999999.99'));
        self::assertSame(-1205, Montant::depuisBase('-12.05'));
        self::assertNull(Montant::depuisBase(null));
        self::assertSame('-12.05', Montant::versBase(-1205));
        self::assertSame('0,05', Montant::saisie(5));
        self::assertSame("−1\u{202F}234,50\u{00A0}€", Montant::afficher(-123450));
        foreach (['0', '0,00', '-5', '1,234', 'abc', '100000000', '1e3'] as $refuse) {
            try {
                Montant::lire($refuse);
                self::fail($refuse.' aurait dû être refusé');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDates(): void
    {
        self::assertNull(Dates::lire(''));
        self::assertSame('2028-02-29', Dates::lire('2028-02-29'));
        self::assertTrue(Dates::inversees('2026-02-02', '2026-02-01'));
        self::assertFalse(Dates::inversees('2026-02-02', '2026-02-02'));
        self::assertFalse(Dates::inversees(null, '2026-02-02'));
        $this->expectException(\InvalidArgumentException::class);
        Dates::lire('2026-02-29');
    }

    public function testCadrageAuDelaDeDixPourCent(): void
    {
        self::assertFalse(Cadrage::differe(1600, 1200, 800, 600));
        self::assertFalse(Cadrage::differe(1100, 1000, 1000, 1000), '10 % tout juste');
        self::assertTrue(Cadrage::differe(1101, 1000, 1000, 1000));
        self::assertTrue(Cadrage::differe(1200, 1600, 1600, 1200));
        self::assertFalse(Cadrage::differe(null, 1600, 1600, 1200));
    }

    public function testModelesEtNatures(): void
    {
        self::assertSame(['etude_devis', 'aides', 'travaux', 'reception'], ModeleChantier::Combles->jalons());
        self::assertCount(6, ModeleChantier::cases());
        self::assertTrue(NatureLigne::Paiement->exigeDate(null));
        self::assertTrue(NatureLigne::Aide->exigeDate(NatureLigne::PERCUE));
        self::assertFalse(NatureLigne::Aide->exigeDate(NatureLigne::ACCORDEE));
        self::assertFalse(NatureLigne::Devis->accepteDevis());
        self::assertTrue(CodePublic::valide(CodePublic::generer()));
    }
}
