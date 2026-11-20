<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Stock;

use PHPUnit\Framework\TestCase;
use PortailAsso\Modules\Stock\Domain\Pret\Pret;
use PortailAsso\Modules\Stock\Domain\Pret\ReglesPret;
use PortailAsso\Modules\Stock\Domain\Pret\StatutPret;

/** ACCEPTANCE_TESTS 10.1 — règles d'un prêt (dates, caution, codes, prolongation, dégradation). */
final class ReglesPretTest extends TestCase
{
    private \DateTimeImmutable $jour;

    protected function setUp(): void
    {
        $this->jour = new \DateTimeImmutable('2026-11-20');
    }

    public function testPretImmediatOuReservation(): void
    {
        [$saisie, $erreurs] = ReglesPret::valider(['date_debut' => '2026-11-20', 'date_retour_prevue' => '2026-12-04', 'caution_montant' => '50,5', 'caution_mode' => '7', 'commentaire' => '  Avec antivol '], $this->jour);
        self::assertSame([], $erreurs);
        self::assertNotNull($saisie);
        self::assertFalse($saisie->estReservation($this->jour));
        self::assertSame(['50.50', 7, 'Avec antivol'], [$saisie->cautionMontant, $saisie->cautionModeId, $saisie->commentaire]);

        $reservation = ReglesPret::valider(['date_debut' => '2026-11-25', 'date_retour_prevue' => '2026-11-25'], $this->jour)[0];
        self::assertNotNull($reservation);
        self::assertTrue($reservation->estReservation($this->jour));
        self::assertNull($reservation->cautionMontant);
        self::assertNull($reservation->cautionModeId, 'pas de mode sans montant');
    }

    public function testErreurs(): void
    {
        self::assertSame(
            ['date_debut' => 'stock.prets.erreurs.debut_passe', 'caution_montant' => 'stock.prets.erreurs.montant', 'commentaire' => 'stock.prets.erreurs.trop_long'],
            ReglesPret::valider(['date_debut' => '2026-11-19', 'date_retour_prevue' => '2026-11-30', 'caution_montant' => 'cinquante', 'commentaire' => str_repeat('a', 2001)], $this->jour)[1],
        );
        self::assertSame(['date_retour_prevue' => 'stock.prets.erreurs.retour_avant_debut'], ReglesPret::valider(['date_debut' => '2026-11-22', 'date_retour_prevue' => '2026-11-21'], $this->jour)[1]);
        self::assertSame(['caution_mode' => 'stock.prets.erreurs.caution_mode'], ReglesPret::valider(['date_debut' => '2026-11-20', 'date_retour_prevue' => '2026-11-21', 'caution_montant' => '20'], $this->jour)[1]);
        self::assertSame(['date_debut' => 'stock.prets.erreurs.date', 'date_retour_prevue' => 'stock.prets.erreurs.date'], ReglesPret::valider(['date_debut' => '2026-02-30', 'date_retour_prevue' => 'demain'], $this->jour)[1]);
    }

    public function testCodesNettoyes(): void
    {
        self::assertSame(['VELO-000001', 'ACC-000002'], ReglesPret::codes([' velo-000001 ', 'ACC-000002 — Casque bleu', '', 'VELO-000001', ['x']]));
        self::assertSame(['VELO-000003'], ReglesPret::codes('velo-000003'));
        self::assertSame([], ReglesPret::codes(null));
    }

    public function testProlongationEtDegradation(): void
    {
        $pret = new Pret(1, 2, StatutPret::EnCours, new \DateTimeImmutable('2026-11-10'), new \DateTimeImmutable('2026-11-24'), null, null, null, null, null, null, 1, 1, new \DateTimeImmutable());
        self::assertSame('2026-12-01', ReglesPret::prolongation('2026-12-01', $pret, $this->jour)[0]?->format('Y-m-d'));
        self::assertSame('stock.prets.erreurs.prolongation_passee', ReglesPret::prolongation('2026-11-19', $pret, $this->jour)[1]);
        self::assertSame('stock.prets.erreurs.prolongation_identique', ReglesPret::prolongation('2026-11-24', $pret, $this->jour)[1]);
        self::assertTrue($pret->enRetard(new \DateTimeImmutable('2026-11-25')));
        self::assertFalse($pret->enRetard(new \DateTimeImmutable('2026-11-24')), 'le jour prévu n\'est pas un retard');
        self::assertSame('P-1', $pret->code());

        self::assertTrue(ReglesPret::degrade(30, 50));
        self::assertFalse(ReglesPret::degrade(30, 30));
        self::assertFalse(ReglesPret::degrade(50, 20), 'réparé pendant le prêt');
        self::assertFalse(ReglesPret::degrade(null, 70), 'état au départ inconnu');
    }
}
