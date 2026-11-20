<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Stock;

use PHPUnit\Framework\TestCase;
use PortailAsso\Modules\Stock\Domain\ReglesObjet;

/** ACCEPTANCE_TESTS 6.4 — validation de la saisie d'un objet, sans base. */
final class ReglesObjetTest extends TestCase
{
    private const AUJOURDHUI = '2026-11-20';

    /**
     * @param array<string, string> $remplacements
     *
     * @return array<string, string>
     */
    private static function saisie(array $remplacements = []): array
    {
        return $remplacements + [
            'categorie' => '3', 'designation' => '  VTC   Peugeot ', 'marque' => 'Peugeot', 'modele' => '', 'couleur' => 'bleu',
            'taille' => 'M', 'numero_serie' => 'WTU123', 'numero_marquage' => '', 'etat' => '10', 'destination' => '11',
            'lieu' => '1', 'date_entree' => '2026-11-20', 'mode_entree' => '12', 'prix_vente_envisage' => '1 200,5 €', 'commentaire' => "Ligne 1\r\nLigne 2",
        ];
    }

    public function testSaisieValideNormalisee(): void
    {
        [$s, $erreurs] = ReglesObjet::valider(self::saisie(), new \DateTimeImmutable(self::AUJOURDHUI.' 15:00'));

        self::assertSame([], $erreurs);
        self::assertNotNull($s);
        self::assertSame('VTC Peugeot', $s->designation);
        self::assertNull($s->modele);
        self::assertSame('1200.50', $s->prixVenteEnvisage);
        self::assertSame("Ligne 1\nLigne 2", $s->commentaire);
        self::assertSame([3, 10, 11, 1, 12], [$s->categorieId, $s->etatId, $s->destinationId, $s->lieuId, $s->modeEntreeId]);
        self::assertSame('VELO-000001 VTC Peugeot Peugeot bleu WTU123 M Ligne 1'."\n".'Ligne 2', $s->texteRecherche('VELO-000001'));
    }

    public function testErreursParChamp(): void
    {
        [$s, $erreurs] = ReglesObjet::valider(self::saisie([
            'designation' => ' ', 'categorie' => 'abc', 'etat' => '0', 'date_entree' => '2026-11-21',
            'prix_vente_envisage' => '-3', 'numero_marquage' => str_repeat('X', 51),
        ]), new \DateTimeImmutable(self::AUJOURDHUI));

        self::assertNull($s);
        self::assertSame([
            'numero_marquage' => 'stock.objets.erreurs.trop_long',
            'designation' => 'stock.objets.erreurs.designation',
            'categorie' => 'stock.objets.erreurs.categorie',
            'etat' => 'stock.objets.erreurs.etat',
            'date_entree' => 'stock.objets.erreurs.date_future',
            'prix_vente_envisage' => 'stock.objets.erreurs.prix',
        ], $erreurs);
    }

    public function testDatesEtPrix(): void
    {
        foreach (['2026-02-30', '20/11/2026', '1899-12-31', ''] as $date) {
            self::assertSame('stock.objets.erreurs.date', ReglesObjet::valider(self::saisie(['date_entree' => $date]), new \DateTimeImmutable(self::AUJOURDHUI))[1]['date_entree'] ?? null, $date);
        }
        self::assertSame('45.00', ReglesObjet::prix('45'));
        self::assertSame('0.50', ReglesObjet::prix('0,5'));
        self::assertNull(ReglesObjet::prix('12,345'));
        self::assertNull(ReglesObjet::prix('1e3'));
        self::assertNull(ReglesObjet::prix('1000000'));
    }
}
