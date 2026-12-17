<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MaisonPatrimoine;

use Blobora\Modules\Maison_patrimoine\Domain\Echeance;
use Blobora\Modules\Maison_patrimoine\Domain\EtatEntretien;
use Blobora\Modules\Maison_patrimoine\Domain\EtatGarantie;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** MAI-04 — fin de garantie et prochaine date d'entretien, fins de mois comprises. */
final class EcheancesTest extends TestCase
{
    /** @return list<array{string, int, string}> */
    public static function dates(): array
    {
        return [
            ['2026-12-17', 24, '2028-12-17'],
            ['2026-01-31', 1, '2026-02-28'],
            ['2028-01-31', 1, '2028-02-29'],
            ['2028-02-29', 12, '2029-02-28'],
            ['2028-02-29', 48, '2032-02-29'],
            ['2026-08-31', 6, '2027-02-28'],
            ['2026-10-31', 1, '2026-11-30'],
            ['2026-12-31', 2, '2027-02-28'],
            ['2026-11-30', 1, '2026-12-30'],
            ['2026-12-01', 12, '2027-12-01'],
            ['2026-06-15', 120, '2036-06-15'],
        ];
    }

    #[DataProvider('dates')]
    public function testAjouterDesMois(string $depart, int $mois, string $attendue): void
    {
        self::assertSame($attendue, Echeance::ajouterMois($depart, $mois));
    }

    public function testDureeHorsLimites(): void
    {
        foreach ([0, -1, Echeance::MOIS_MAX + 1] as $mois) {
            try {
                Echeance::ajouterMois('2026-12-17', $mois);
                self::fail($mois.' mois auraient dû être refusés');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testEtatDUneGarantie(): void
    {
        $jour = new \DateTimeImmutable('2026-12-17');
        self::assertSame(EtatGarantie::Expiree, EtatGarantie::calculer('2024-12-16', '2026-12-16', $jour));
        self::assertSame(EtatGarantie::Bientot, EtatGarantie::calculer('2024-12-17', '2026-12-17', $jour), 'le dernier jour est couvert');
        self::assertSame(EtatGarantie::Bientot, EtatGarantie::calculer('2025-02-15', '2027-02-15', $jour), 'soixantième jour');
        self::assertSame(EtatGarantie::EnCours, EtatGarantie::calculer('2025-02-16', '2027-02-16', $jour));
        self::assertSame(EtatGarantie::AVenir, EtatGarantie::calculer('2026-12-18', '2028-12-18', $jour));
    }

    public function testEtatDUnEntretien(): void
    {
        $jour = new \DateTimeImmutable('2026-12-17');
        self::assertSame(EtatEntretien::SansDate, EtatEntretien::calculer(null, $jour));
        self::assertSame(EtatEntretien::EnRetard, EtatEntretien::calculer('2026-12-16', $jour));
        self::assertSame(EtatEntretien::Bientot, EtatEntretien::calculer('2026-12-17', $jour));
        self::assertSame(EtatEntretien::Bientot, EtatEntretien::calculer('2027-01-01', $jour), 'quinzième jour');
        self::assertSame(EtatEntretien::AJour, EtatEntretien::calculer('2027-01-02', $jour));
    }

    public function testProchaineDateDepuisLaRealisationReelleSinonLaPose(): void
    {
        self::assertSame('2027-03-20', EtatEntretien::prochaine('2026-03-20', '2020-01-01', 12));
        self::assertSame('2021-01-01', EtatEntretien::prochaine(null, '2020-01-01', 12));
        self::assertNull(EtatEntretien::prochaine(null, null, 12));
    }
}
