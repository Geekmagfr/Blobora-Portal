<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Stock;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\DisponibiliteCalculator;
use PortailAsso\Modules\Stock\Domain\EtapeConfie;
use PortailAsso\Modules\Stock\Domain\FaitsDisponibilite;

/** ACCEPTANCE_TESTS 6.11 — règle de priorité de SPECIFICATION.md §6. */
final class DisponibiliteCalculatorTest extends TestCase
{
    /** @return iterable<string, array{0: FaitsDisponibilite, 1: Disponibilite}> */
    public static function cas(): iterable
    {
        yield 'objet neuf en stock' => [new FaitsDisponibilite(), Disponibilite::Disponible];
        yield 'corbeille avant tout' => [new FaitsDisponibilite(dansLaCorbeille: true, sorti: true, confie: true, pretActif: true), Disponibilite::Corbeille];
        yield 'sorti avant confié et prêt' => [new FaitsDisponibilite(sorti: true, confie: true, pretActif: true), Disponibilite::Sorti];
        yield 'confié déposé par défaut' => [new FaitsDisponibilite(confie: true, pretActif: true), Disponibilite::ConfieDepose];
        yield 'confié en cours' => [new FaitsDisponibilite(confie: true, etapeConfie: EtapeConfie::EnCours), Disponibilite::ConfieEnCours];
        yield 'confié à récupérer' => [new FaitsDisponibilite(confie: true, etapeConfie: EtapeConfie::ARecuperer), Disponibilite::ConfieARecuperer];
        yield 'confié rendu = sorti' => [new FaitsDisponibilite(confie: true, etapeConfie: EtapeConfie::Rendu, pretActif: true), Disponibilite::Sorti];
        yield 'prêté avant réservé et intervention' => [new FaitsDisponibilite(pretActif: true, pretAVenir: true, interventionBloquante: true), Disponibilite::Prete];
        yield 'réservé avant intervention' => [new FaitsDisponibilite(pretAVenir: true, interventionBloquante: true), Disponibilite::Reserve];
        yield 'intervention bloquante' => [new FaitsDisponibilite(interventionBloquante: true), Disponibilite::EnIntervention];
        yield 'étape de confié ignorée si non confié' => [new FaitsDisponibilite(etapeConfie: EtapeConfie::EnCours), Disponibilite::Disponible];
    }

    #[DataProvider('cas')]
    public function testPriorites(FaitsDisponibilite $faits, Disponibilite $attendue): void
    {
        self::assertSame($attendue, DisponibiliteCalculator::calculer($faits));
    }
}
