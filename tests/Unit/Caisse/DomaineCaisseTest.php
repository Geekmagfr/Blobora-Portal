<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Caisse;

use PHPUnit\Framework\TestCase;
use PortailAsso\Modules\Caisse\Domain\Encaissement;
use PortailAsso\Modules\Caisse\Domain\GenerateurEcritures;
use PortailAsso\Modules\Caisse\Domain\Montant;
use PortailAsso\Modules\Caisse\Domain\Moyen;
use PortailAsso\Modules\Caisse\Domain\ReglesEncaissement;
use PortailAsso\Modules\Caisse\Domain\Remise;
use PortailAsso\Modules\Caisse\Domain\TypePiece;

/** Règles du module Caisse (modules/adherents/SPECIFICATION.md §3, §7.4, ADR 0030). */
final class DomaineCaisseTest extends TestCase
{
    public function testMontantsEnCentimes(): void
    {
        self::assertSame(500, Montant::lire('5'));
        self::assertSame(1250, Montant::lire('12,5'));
        self::assertSame(1250, Montant::lire('12.50'));
        self::assertSame(120000, Montant::lire('1 200 €'));
        self::assertSame(7, Montant::lire('0,07'));
        foreach (['0', '0,00', '-5', '12,345', 'abc', '', '100000,01', '1e3'] as $invalide) {
            self::assertNull(Montant::lire($invalide), $invalide);
        }
        self::assertSame('12,50', Montant::saisie(1250));
        self::assertSame('1250.00', Montant::decimal(125000));
        self::assertSame("1\u{202F}250,00\u{00A0}€", Montant::afficher(125000));
        self::assertSame(3050, Montant::depuisDecimal('30.50'));
    }

    public function testDateDeLEncaissement(): void
    {
        $aujourdhui = new \DateTimeImmutable('2026-11-27');
        self::assertSame('2026-11-27', ReglesEncaissement::date('', $aujourdhui)[0]?->format('Y-m-d'));
        self::assertSame('2026-10-28', ReglesEncaissement::date('2026-10-28', $aujourdhui)[0]?->format('Y-m-d'));
        self::assertSame('caisse.erreurs.date_ancienne', ReglesEncaissement::date('2026-10-27', $aujourdhui)[1]);
        self::assertSame('caisse.erreurs.date_future', ReglesEncaissement::date('2026-11-28', $aujourdhui)[1]);
        self::assertSame('caisse.erreurs.date', ReglesEncaissement::date('2026-02-30', $aujourdhui)[1]);
    }

    public function testAnnulationParLAuteurPendantQuinzeMinutes(): void
    {
        $cree = new \DateTimeImmutable('2026-11-27 10:00:00');
        self::assertTrue(ReglesEncaissement::annulableParAuteur($cree, new \DateTimeImmutable('2026-11-27 10:15:00')));
        self::assertFalse(ReglesEncaissement::annulableParAuteur($cree, new \DateTimeImmutable('2026-11-27 10:15:01')));
    }

    public function testNumerosDePiece(): void
    {
        self::assertSame('ENC-2026-0042', TypePiece::Encaissement->numero(2026, 42));
        self::assertSame('REM-2027-10000', TypePiece::Remise->numero(2027, 10000));
        self::assertTrue(TypePiece::estNumero('ENC-2026-0042'));
        self::assertFalse(TypePiece::estNumero('ENC-26-42'));
        self::assertSame(['especes', 'cheque'], Moyen::avecCaisse());
    }

    public function testEcrituresDUnEncaissementEtDeSonAnnulation(): void
    {
        $generateur = new GenerateurEcritures(['cheque' => '5112', 'virement' => '512', 'helloasso' => ''], '512');
        $especes = self::encaissement(Moyen::Especes, null);
        [$e] = $generateur->pourEncaissement($especes, '754', '530', 'Marc Lemoine');
        self::assertSame(['ENC-2026-0001', 'REVENUE', '530', '754', 500, 'Don — Marc Lemoine'], [$e->piece, $e->type, $e->debit, $e->credit, $e->montantCentimes, $e->libelle]);

        $annule = self::encaissement(Moyen::Cheque, new \DateTimeImmutable('2026-11-28 09:30'));
        $ecritures = $generateur->pourEncaissement($annule, '754', '530', null);
        self::assertCount(2, $ecritures);
        self::assertSame(['5112', '754'], [$ecritures[0]->debit, $ecritures[0]->credit]);
        self::assertSame(['ENC-2026-0001-ANNUL', '754', '5112', '2026-11-28'], [$ecritures[1]->piece, $ecritures[1]->debit, $ecritures[1]->credit, $ecritures[1]->date->format('Y-m-d')]);

        // Compte manquant : « ? », pour que l'export le montre au lieu de le taire.
        [$sansCompte] = $generateur->pourEncaissement(self::encaissement(Moyen::HelloAsso, null), null, null, null);
        self::assertSame(['?', '?'], [$sansCompte->debit, $sansCompte->credit]);
    }

    public function testEcrituresDUneRemise(): void
    {
        $generateur = new GenerateurEcritures(['cheque' => '5112', 'virement' => '512', 'helloasso' => ''], '512');
        $remise = new Remise(1, 'REM-2026-0001', new \DateTimeImmutable('2026-11-30'), 1, 'Caisse atelier', 'B-12', 3000, 2500, 'Gaëlle', new \DateTimeImmutable(), null, null);
        $ecritures = $generateur->pourRemise($remise, ['especes' => 3000, 'cheque' => 2500], '530');
        self::assertSame([['REM-2026-0001-ESP', '512', '530', 3000], ['REM-2026-0001-CHQ', '512', '5112', 2500]],
            array_map(static fn ($e): array => [$e->piece, $e->debit, $e->credit, $e->montantCentimes], $ecritures));
        $seule = $generateur->pourRemise($remise, ['especes' => 3000, 'cheque' => 0], '530');
        self::assertSame('REM-2026-0001', $seule[0]->piece);
        $annulee = new Remise(1, 'REM-2026-0001', new \DateTimeImmutable('2026-11-30'), 1, 'Caisse atelier', null, 3000, 0, 'Gaëlle', new \DateTimeImmutable(), new \DateTimeImmutable('2026-12-01 08:00'), 'Erreur');
        $lignes = $generateur->pourRemise($annulee, ['especes' => 3000, 'cheque' => 0], '530');
        self::assertSame(['REM-2026-0001', 'REM-2026-0001-ANNUL'], array_map(static fn ($e): string => $e->piece, $lignes));
        self::assertSame(['530', '512'], [$lignes[1]->debit, $lignes[1]->credit]);
    }

    private static function encaissement(Moyen $moyen, ?\DateTimeImmutable $annuleLe): Encaissement
    {
        return new Encaissement(1, 'ENC-2026-0001', new \DateTimeImmutable('2026-11-27'), 500, 1, 'don', 'Don', $moyen, null, null,
            $moyen->passeParCaisse() ? 1 : null, $moyen->passeParCaisse() ? 'Caisse atelier' : null, null, null, null, null, null, 1, 'Bernard',
            new \DateTimeImmutable('2026-11-27 10:00'), null, null, $annuleLe, null === $annuleLe ? null : 'Gaëlle', null === $annuleLe ? null : 'Erreur');
    }
}
