<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Domain\Temps\Ecoule;
use PortailAsso\Core\Taches\RapportTache;

/** Phase 39 : temps écoulé rédigé et comptes rendus de tâches au singulier ou au pluriel. */
final class TempsEtRapportTest extends TestCase
{
    public function testTempsEcoule(): void
    {
        $maintenant = new \DateTimeImmutable('2026-11-28 12:00:00', new \DateTimeZone('UTC'));
        $cas = [
            '2026-11-28 11:59:30' => ['core.temps.a_l_instant', []],
            '2026-11-28 11:15:00' => ['core.temps.minutes', ['nombre' => 45]],
            '2026-11-28 10:00:00' => ['core.temps.heures', ['nombre' => 2]],
            '2026-11-27 09:00:00' => ['core.temps.hier', []],
            '2026-11-20 12:00:00' => ['core.temps.jours', ['nombre' => 8]],
            '2026-09-01 08:00:00' => ['core.temps.le', ['date' => '01/09/2026']],
            '2026-11-28 12:05:00' => ['core.temps.a_l_instant', []],
        ];
        foreach ($cas as $moment => $attendu) {
            self::assertSame($attendu, Ecoule::depuis(new \DateTimeImmutable($moment, new \DateTimeZone('UTC')), $maintenant), $moment);
        }
    }

    public function testRapportAuSingulierOuAuPluriel(): void
    {
        self::assertSame('Aucune fiche à supprimer.', RapportTache::nombre(0, 'Aucune fiche à supprimer.', '1 fiche supprimée.', '%d fiches supprimées.'));
        self::assertSame('1 fiche supprimée.', RapportTache::nombre(1, 'Aucune fiche à supprimer.', '1 fiche supprimée.', '%d fiches supprimées.'));
        self::assertSame('3 fiches supprimées.', RapportTache::nombre(3, 'Aucune fiche à supprimer.', '1 fiche supprimée.', '%d fiches supprimées.'));
        self::assertFalse((new RapportTache('Rien à envoyer.'))->aRegarder);
    }
}
