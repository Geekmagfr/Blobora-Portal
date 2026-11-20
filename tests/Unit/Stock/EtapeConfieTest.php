<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Stock;

use PHPUnit\Framework\TestCase;
use PortailAsso\Modules\Stock\Domain\ActionConfie;
use PortailAsso\Modules\Stock\Domain\EtapeConfie;

/** ACCEPTANCE_TESTS 9.2 — cycle d'un objet confié (avancement manuel jusqu'à la phase 11). */
final class EtapeConfieTest extends TestCase
{
    public function testCycleComplet(): void
    {
        $etape = EtapeConfie::Depose;
        $parcours = [
            [ActionConfie::Commencer, EtapeConfie::EnCours],
            [ActionConfie::Terminer, EtapeConfie::ARecuperer],
            [ActionConfie::Rendre, EtapeConfie::Rendu],
            [ActionConfie::NouveauDepot, EtapeConfie::Depose],
        ];
        foreach ($parcours as [$action, $attendue]) {
            $etape = $etape->apres($action);
            self::assertSame($attendue, $etape, $action->value);
        }
    }

    public function testTransitionsInterdites(): void
    {
        self::assertNull(EtapeConfie::EnCours->apres(ActionConfie::Commencer));
        self::assertNull(EtapeConfie::ARecuperer->apres(ActionConfie::Terminer));
        self::assertNull(EtapeConfie::Rendu->apres(ActionConfie::Rendre));
        self::assertNull(EtapeConfie::Depose->apres(ActionConfie::NouveauDepot));
        self::assertNull(EtapeConfie::Rendu->apres(ActionConfie::Commencer));
        self::assertSame(EtapeConfie::EnCours, EtapeConfie::ARecuperer->apres(ActionConfie::Commencer), 'reprise du travail');
        self::assertSame(EtapeConfie::ARecuperer, EtapeConfie::Depose->apres(ActionConfie::Terminer), 'petite réparation immédiate');
    }

    public function testActionsProposeesEtDon(): void
    {
        self::assertSame([ActionConfie::Commencer, ActionConfie::Terminer, ActionConfie::Rendre], EtapeConfie::Depose->actions());
        self::assertSame([ActionConfie::NouveauDepot], EtapeConfie::Rendu->actions());
        self::assertTrue(EtapeConfie::ARecuperer->donPossible());
        self::assertFalse(EtapeConfie::Rendu->donPossible());
    }
}
