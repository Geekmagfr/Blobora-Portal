<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Stock;

use PHPUnit\Framework\TestCase;
use PortailAsso\Modules\Stock\Domain\Intervention\Intervention;
use PortailAsso\Modules\Stock\Domain\Intervention\ReglesIntervention;
use PortailAsso\Modules\Stock\Domain\Intervention\StatutIntervention;

/** ACCEPTANCE_TESTS 11.1 — règles d'une intervention (saisie, temps passé, retard). */
final class ReglesInterventionTest extends TestCase
{
    public function testSaisie(): void
    {
        [$saisie, $erreurs] = ReglesIntervention::valider(['type' => '3', 'priorite' => '2', 'description' => "  Frein arrière\r\nqui frotte ", 'bloquante' => '1', 'date_prevue' => '2026-11-25']);
        self::assertSame([], $erreurs);
        self::assertNotNull($saisie);
        self::assertSame([3, 2, "Frein arrière\nqui frotte", true, '2026-11-25'], [$saisie->typeId, $saisie->prioriteId, $saisie->description, $saisie->bloquante, $saisie->datePrevue?->format('Y-m-d')]);
        self::assertFalse(ReglesIntervention::valider(['type' => '3', 'priorite' => '2', 'description' => 'x'])[0]?->bloquante, 'case décochée');

        self::assertSame(
            ['type' => 'stock.interventions.erreurs.type', 'priorite' => 'stock.interventions.erreurs.priorite', 'description' => 'stock.interventions.erreurs.description', 'date_prevue' => 'stock.interventions.erreurs.date'],
            ReglesIntervention::valider(['type' => 'x', 'description' => '   ', 'date_prevue' => '2026-13-01'])[1],
        );
        self::assertSame(['description' => 'stock.interventions.erreurs.trop_long'], ReglesIntervention::valider(['type' => '1', 'priorite' => '1', 'description' => str_repeat('a', 5001)])[1]);
    }

    public function testTempsPasse(): void
    {
        foreach (['' => null, '45' => 45, '45 min' => 45, '1h30' => 90, '1 h 05' => 65, '2h' => 120, '1:15' => 75, '5999' => 5999] as $saisie => $minutes) {
            self::assertSame([$minutes, null], ReglesIntervention::tempsPasse((string) $saisie), (string) $saisie);
        }
        foreach (['une heure', '1h75', '6000', '-5', '1.5'] as $saisie) {
            self::assertSame([null, 'stock.interventions.erreurs.temps'], ReglesIntervention::tempsPasse($saisie), $saisie);
        }
        self::assertSame(['45 min', '2 h', '1 h 05', ''], [ReglesIntervention::formaterTemps(45), ReglesIntervention::formaterTemps(120), ReglesIntervention::formaterTemps(65), ReglesIntervention::formaterTemps(null)]);
    }

    public function testRetardEtStatuts(): void
    {
        $intervention = new Intervention(12, 1, 1, 'x', 1, StatutIntervention::AFaire, true, null, null, new \DateTimeImmutable('2026-11-19'), null, null, null, null, 1, 1, new \DateTimeImmutable());
        self::assertTrue($intervention->enRetard(new \DateTimeImmutable('2026-11-20')));
        self::assertFalse($intervention->enRetard(new \DateTimeImmutable('2026-11-19')));
        self::assertSame('I-12', $intervention->code());
        self::assertTrue(StatutIntervention::EnCours->estOuverte());
        self::assertFalse(StatutIntervention::Terminee->estOuverte());
        self::assertFalse(StatutIntervention::Annulee->estOuverte());
    }
}
