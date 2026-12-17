<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MaisonPatrimoine;

use Blobora\Modules\Maison_patrimoine\Domain\ColonneEcheance;
use Blobora\Modules\Maison_patrimoine\Domain\ControleEcheancier;
use Blobora\Modules\Maison_patrimoine\Domain\EcheancierCredit;
use Blobora\Modules\Maison_patrimoine\Domain\LectureEcheancier;
use Blobora\Modules\Maison_patrimoine\Domain\LigneEcheance;
use Blobora\Modules\Maison_patrimoine\Domain\NatureEcheancier;
use Blobora\Modules\Maison_patrimoine\Domain\TableauCsv;
use PHPUnit\Framework\TestCase;

/** MAI-07 — lecture d'un échéancier, contrôles et indicateurs (SPECIFICATION §9.1, §9.2). */
final class CreditTest extends TestCase
{
    private const COLONNES = ['numero' => 0, 'date' => 1, 'capital' => 2, 'interets' => 3, 'assurance' => 4, 'restant_du' => 5];

    public function testLitUnTableauDeBanque(): void
    {
        $csv = "N°;Date;Capital amorti;Intérêts;Assurance;Capital restant dû\r\n1;05/01/2026;1 000,00;50,00;10,00;2 000,00\r\n\r\n2;05/02/2026;1 000,00;25,00;10,00;1 000,00\n3;05/03/2026;1000;0;10;0\n";
        $tableau = TableauCsv::lire($csv);
        self::assertSame(';', $tableau->separateur);
        self::assertSame(4, \count($tableau->lignes));
        [$lignes, $erreurs] = LectureEcheancier::lire($tableau, self::COLONNES, true, NatureEcheancier::Pret);
        self::assertSame([], $erreurs);
        self::assertCount(3, $lignes);
        self::assertEquals(new LigneEcheance('2026-01-05', 100000, 5000, 1000, 200000, 1), $lignes[0]);
        self::assertSame(0, $lignes[2]->restantDu);
        self::assertSame([], ControleEcheancier::ecarts($lignes, 300000));
    }

    public function testDevineLesColonnesEtLeSeparateur(): void
    {
        self::assertSame(["\t", ','], [TableauCsv::lire("a\tb\tc\n1\t2\t3")->separateur, TableauCsv::lire("Date,Capital\n2026-01-01,\"1,234.50\"")->separateur]);
        $titres = ['N°' => ColonneEcheance::Numero, "Date d'échéance" => ColonneEcheance::Date, 'Capital amorti' => ColonneEcheance::Capital, 'Intérêts' => ColonneEcheance::Interets,
            'Assurance' => ColonneEcheance::Assurance, 'Capital restant dû' => ColonneEcheance::RestantDu, 'Reste à rembourser' => ColonneEcheance::RestantDu, 'Mensualité' => null];
        foreach ($titres as $titre => $attendue) {
            self::assertSame($attendue, ColonneEcheance::deviner($titre), $titre);
        }
        // Windows-1252 converti en UTF-8.
        self::assertSame('Intérêts', TableauCsv::lire(mb_convert_encoding("Intérêts;Date\n1;2", 'Windows-1252', 'UTF-8'))->lignes[0][0]);
    }

    public function testMontantsEtDates(): void
    {
        foreach (['1 234,56' => 123456, '1234.5' => 123450, '1,234.56' => 123456, '1.234,56' => 123456, '0' => 0, '12 €' => 1200, '' => null] as $texte => $attendu) {
            self::assertSame($attendu, LectureEcheancier::montant((string) $texte), (string) $texte);
        }
        foreach (['-5', '1,2,3', 'abc', '12,345'] as $faux) {
            try {
                LectureEcheancier::montant($faux);
                self::fail($faux);
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame(['2026-01-05', '2026-12-31', '2024-02-29', null, null], [LectureEcheancier::date('05/01/2026'), LectureEcheancier::date('2026-12-31'),
            LectureEcheancier::date('29.02.2024'), LectureEcheancier::date('29/02/2026'), LectureEcheancier::date('2026/01/05')]);
    }

    public function testRefuseLesDatesNonCroissantesEtLesMontantsIllisibles(): void
    {
        $tableau = TableauCsv::lire("1;05/02/2026;100;1;0;\n2;05/01/2026;100;1;0;\n3;pas une date;100;1;0;\n4;05/03/2026;abc;1;0;");
        [, $erreurs] = LectureEcheancier::lire($tableau, self::COLONNES, false, NatureEcheancier::Pret);
        self::assertSame([['ligne' => 2, 'cle' => 'ordre'], ['ligne' => 3, 'cle' => 'date'], ['ligne' => 4, 'cle' => 'montant']], $erreurs);
        self::assertSame([['ligne' => 0, 'cle' => 'colonne_date']], LectureEcheancier::lire($tableau, ['capital' => 2], false, NatureEcheancier::Pret)[1]);
        self::assertSame([['ligne' => 0, 'cle' => 'colonne_assurance']], LectureEcheancier::lire($tableau, ['date' => 1, 'capital' => 2], false, NatureEcheancier::Assurance)[1]);
        foreach (['taille' => str_repeat('x', TableauCsv::TAILLE_MAX + 1), 'lignes' => str_repeat("1;2\n", TableauCsv::LIGNES_MAX + 1), 'vide' => "\n ;; \n"] as $raison => $texte) {
            try {
                TableauCsv::lire($texte);
                self::fail($raison);
            } catch (\InvalidArgumentException $e) {
                self::assertSame($raison, $e->getMessage());
            }
        }
    }

    public function testEcartsAUnEuroPres(): void
    {
        $lignes = [new LigneEcheance('2026-01-05', 100000, restantDu: 200050), new LigneEcheance('2026-02-05', 100000, restantDu: 99000), new LigneEcheance('2026-03-05', 100000, restantDu: 0)];
        self::assertSame([['cle' => 'restant', 'parametres' => ['date' => '2026-02-05', 'lu' => 99000, 'calcule' => 100050]], ['cle' => 'restant', 'parametres' => ['date' => '2026-03-05', 'lu' => 0, 'calcule' => -1000]]],
            ControleEcheancier::ecarts($lignes, 300000), 'le 5 janvier, 50 centimes sont tolérés');
        self::assertSame('capital', ControleEcheancier::ecarts($lignes, 300101)[0]['cle']);
        self::assertSame([], ControleEcheancier::ecarts([new LigneEcheance('2026-01-05', 99901)], 100000), 'un euro de tolérance');
    }

    public function testUnNouvelEcheancierNeChangeQueLaSuite(): void
    {
        $initial = ['nature' => 'pret', 'date_effet' => '2026-01-05', 'lignes' => [
            new LigneEcheance('2026-01-05', 1000, 300), new LigneEcheance('2026-02-05', 1000, 290), new LigneEcheance('2026-03-05', 1000, 280), new LigneEcheance('2026-04-05', 1000, 270)]];
        $renegocie = ['nature' => 'pret', 'date_effet' => '2026-03-01', 'lignes' => [new LigneEcheance('2026-02-05', 9, 9), new LigneEcheance('2026-03-05', 1500, 100), new LigneEcheance('2026-04-05', 500, 50)]];
        $assurance = ['nature' => 'assurance', 'date_effet' => '2026-01-01', 'lignes' => [new LigneEcheance('2026-01-05', assurance: 40), new LigneEcheance('2026-03-05', assurance: 40)]];
        $lignes = EcheancierCredit::enVigueur([$renegocie, $assurance, $initial]);
        self::assertSame([[1000, 300, 40], [1000, 290, 0], [1500, 100, 40], [500, 50, 0]], array_map(static fn (LigneEcheance $l): array => [$l->capital, $l->interets, $l->assurance], $lignes));
        self::assertSame(2000, EcheancierCredit::capitalAmortiAvant([$initial, $renegocie, $assurance], '2026-03-01'));

        $i = EcheancierCredit::indicateurs($lignes, '2026-03-05');
        self::assertSame(['capital' => 3500, 'interets' => 690, 'assurance' => 80, 'total' => 4270], $i['paye'], 'payée le jour même');
        self::assertSame(['capital' => 500, 'interets' => 50, 'assurance' => 0, 'total' => 550], $i['du']);
        self::assertSame([3, 1, '2026-04-05', false, ['annees' => 0, 'mois' => 1, 'jours' => 0]], [$i['payees'], $i['restantes'], $i['derniere'], $i['termine'], $i['rebours']]);
        $fin = EcheancierCredit::indicateurs($lignes, '2026-04-05');
        self::assertSame([true, null, 0], [$fin['termine'], $fin['rebours'], $fin['du']['total']]);
        self::assertSame(['annees' => 19, 'mois' => 11, 'jours' => 27], EcheancierCredit::rebours('2026-01-09', '2046-01-05'));
        self::assertSame([null, false, null], [EcheancierCredit::indicateurs([], '2026-01-01')['derniere'], EcheancierCredit::indicateurs([], '2026-01-01')['termine'], EcheancierCredit::indicateurs([], '2026-01-01')['rebours']]);
    }
}
