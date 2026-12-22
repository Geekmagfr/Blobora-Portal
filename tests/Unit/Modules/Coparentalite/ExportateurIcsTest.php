<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Modules\Coparentalite;

use Blobora\Modules\Coparentalite\Domain\CalculateurCalendrier;
use Blobora\Modules\Coparentalite\Domain\CalendrierScolaireOfficiel;
use Blobora\Modules\Coparentalite\Domain\JoursFeriesFrance;
use Blobora\Modules\Coparentalite\Domain\PartageVacances;
use Blobora\Modules\Coparentalite\Service\ExportateurIcs;
use PHPUnit\Framework\TestCase;

final class ExportateurIcsTest extends TestCase
{
    public function testExporteLesGardesPassagesFeriesEtCacheLePrenomParDefaut(): void
    {
        $planning = $this->planning();
        $ics = $this->exportateur()->exporter(42, $planning, 2027);

        self::assertStringStartsWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", $ics);
        self::assertStringContainsString('SUMMARY:Garde — chez Parent A', $ics);
        self::assertStringContainsString('DTSTART;VALUE=DATE:20270101', $ics);
        self::assertStringContainsString('DTEND;VALUE=DATE:20270103', $ics);
        self::assertStringContainsString('DTSTART:20270103T154500Z', $ics);
        self::assertStringContainsString('SUMMARY:Jour férié — Jour de l’an', $ics);
        self::assertStringContainsString('SUMMARY:Vacances scolaires — Hiver (zone A)', $ics);
        self::assertStringNotContainsString('Léa', $ics);
    }

    public function testEchappeLeTexteEtInclutLePrenomUniquementSurDemande(): void
    {
        $planning = $this->planning();
        $planning['parent_a_libelle'] = "Parent, A;\\\navec un libellé très long pour vérifier que les lignes sont bien pliées sans casser les caractères accentués";
        $ics = $this->exportateur()->exporter(42, $planning, 2027, [], true, 'Léa');

        self::assertStringContainsString('Léa', $ics);
        self::assertStringContainsString('Parent\\, A\\;\\\\\\navec', $ics);
        self::assertMatchesRegularExpression('/\r\n /', $ics);
        foreach (explode("\r\n", rtrim($ics, "\r\n")) as $ligne) {
            self::assertLessThanOrEqual(75, strlen($ligne));
        }
    }

    public function testUneExceptionAccepteeSupprimeLePassageEtModifieLaGarde(): void
    {
        $ics = $this->exportateur()->exporter(42, $this->planning(), 2027, ['2027-01-03' => 'a']);

        self::assertStringContainsString('DTEND;VALUE=DATE:20270104', $ics);
        self::assertStringNotContainsString('passage-2027-01-03', $ics);
    }

    public function testLesIdentifiantsDesEvenementsInchangesRestentStablesApresUnEchange(): void
    {
        $exportateur = $this->exportateur();
        $initial = $exportateur->exporter(42, $this->planning(), 2027);
        $avecEchange = $exportateur->exporter(42, $this->planning(), 2027, ['2027-01-03' => 'a']);

        self::assertSame($this->uidDuJourFerie($initial), $this->uidDuJourFerie($avecEchange));
    }

    public function testExporteUnPassageConfigureAMinuit(): void
    {
        $planning = $this->planning();
        $planning['motif'] = ['debut' => '2026-12-31', 'fuseau' => 'Europe/Paris', 'segments' => [
            ['parent' => 'a', 'jours' => 1, 'heure_passage' => '00:00'], ['parent' => 'b', 'jours' => 1, 'heure_passage' => '09:00'],
        ]];
        $ics = $this->exportateur()->exporter(42, $planning, 2027);

        self::assertStringContainsString('DTSTART:20261231T230000Z', $ics);
        self::assertStringContainsString('SUMMARY:Passage de Parent A vers Parent B', $ics);
    }

    public function testUnPassageDuPremierJanvierUtiliseLHeureDuParentSortant(): void
    {
        $planning = $this->planning();
        $planning['motif'] = ['debut' => '2026-12-28', 'fuseau' => 'Europe/Paris', 'segments' => [
            ['parent' => 'a', 'jours' => 2, 'heure_passage' => '16:45'], ['parent' => 'b', 'jours' => 2, 'heure_passage' => '09:00'],
        ]];
        $ics = $this->exportateur()->exporter(42, $planning, 2027);

        self::assertStringContainsString('DTSTART:20270101T080000Z', $ics);
        self::assertStringContainsString('SUMMARY:Passage de Parent B vers Parent A', $ics);
        self::assertStringNotContainsString('DTSTART;VALUE=DATE:20261231', $ics);
    }

    private function uidDuJourFerie(string $ics): ?string
    {
        foreach (explode("BEGIN:VEVENT\r\n", $ics) as $evenement) {
            $evenement = str_replace("\r\n ", '', $evenement);
            if (str_contains($evenement, 'SUMMARY:Jour férié — Jour de l’an') && preg_match('/^UID:(.+)$/m', $evenement, $correspondance)) {
                return $correspondance[1];
            }
        }

        return null;
    }

    private function exportateur(): ExportateurIcs
    {
        return new ExportateurIcs(new CalculateurCalendrier(), new CalendrierScolaireOfficiel(), new PartageVacances(), new JoursFeriesFrance());
    }

    /** @return array<string, mixed> */
    private function planning(): array
    {
        return ['zone_scolaire' => 'A', 'departement' => '', 'parent_a_libelle' => 'Parent A', 'parent_b_libelle' => 'Parent B', 'lieu_passage' => 'École, entrée principale',
            'motif' => ['debut' => '2027-01-01', 'fuseau' => 'Europe/Paris', 'segments' => [
                ['parent' => 'a', 'jours' => 2, 'heure_passage' => '16:45'], ['parent' => 'b', 'jours' => 2, 'heure_passage' => '16:45'],
            ]], 'vacances' => ['mode' => 'aucun', 'parent_debut' => 'a']];
    }
}
