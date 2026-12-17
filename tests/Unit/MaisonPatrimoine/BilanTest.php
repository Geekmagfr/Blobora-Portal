<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\MaisonPatrimoine;

use Blobora\Modules\Maison_patrimoine\Domain\Bilan;
use Blobora\Modules\Maison_patrimoine\Domain\EtatChantier;
use Blobora\Modules\Maison_patrimoine\Domain\Ligne;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\NatureLigne;
use PHPUnit\Framework\TestCase;

/** MAI-02 — calculs d'un chantier (modules/maison_patrimoine/SPECIFICATION.md §4.4.2), en centimes. */
final class BilanTest extends TestCase
{
    private int $id = 0;

    private function ligne(NatureLigne $nature, int $euros, ?string $etat = null, ?int $devis = null, bool $solde = false): Ligne
    {
        return new Ligne(++$this->id, $nature, $euros * 100, $etat, $solde, $devis);
    }

    public function testExempleDeControleDeLaSpecification(): void
    {
        $devis = $this->ligne(NatureLigne::Devis, 11_500, NatureLigne::RETENU);
        $b = Bilan::calculer(EtatChantier::EnCours, 12_000_00, [
            $devis,
            $this->ligne(NatureLigne::Facture, 4_000, null, $devis->id),
            $this->ligne(NatureLigne::Facture, 300),
            $this->ligne(NatureLigne::Paiement, 4_300),
            $this->ligne(NatureLigne::Aide, 2_000, NatureLigne::PERCUE),
            $this->ligne(NatureLigne::Aide, 1_500, NatureLigne::ACCORDEE),
            $this->ligne(NatureLigne::Aide, 900, NatureLigne::DEMANDEE),
            $this->ligne(NatureLigne::Devis, 13_000, NatureLigne::REFUSE),
            $this->ligne(NatureLigne::Devis, 12_500, NatureLigne::RECU),
        ]);
        self::assertSame(11_800_00, $b->attendu);
        self::assertSame(7_500_00, $b->resteAPayer());
        self::assertSame(9_800_00, $b->net());
        self::assertSame(8_300_00, $b->netApresAides());
        self::assertSame(-200_00, $b->ecart());
        self::assertSame(-17, $b->ecartDixiemes());
        self::assertSame("−1,7\u{00A0}%", Montant::pourcentage(-17));
        self::assertSame(4_300_00, $b->facture);
    }

    public function testExempleDAbandonDeLaSpecification(): void
    {
        $a = $this->ligne(NatureLigne::Devis, 10_000, NatureLigne::RETENU);
        $b = $this->ligne(NatureLigne::Devis, 3_000, NatureLigne::RETENU);
        $lignes = [$a, $b, $this->ligne(NatureLigne::Facture, 4_000, null, $a->id), $this->ligne(NatureLigne::Paiement, 1_000, null, $a->id),
            $this->ligne(NatureLigne::Paiement, 500, null, $b->id)];
        $bilan = Bilan::calculer(EtatChantier::Abandonne, null, $lignes);
        self::assertSame([4_500_00, 1_500_00, 3_000_00], [$bilan->attendu, $bilan->paye, $bilan->resteAPayer()]);
        self::assertSame(13_000_00, Bilan::calculer(EtatChantier::EnCours, null, $lignes)->attendu, 'avant abandon, les deux devis comptent');
    }

    public function testDevisSoldeAvoirEtTropPercu(): void
    {
        $devis = $this->ligne(NatureLigne::Devis, 1_000, NatureLigne::RETENU, null, true);
        $b = Bilan::calculer(EtatChantier::Termine, null, [$devis, $this->ligne(NatureLigne::Facture, 900, null, $devis->id),
            $this->ligne(NatureLigne::Avoir, 100, null, $devis->id), $this->ligne(NatureLigne::Paiement, 850, null, $devis->id)]);
        self::assertSame(800_00, $b->attendu, 'devis soldé : seul le facturé compte, avoir déduit');
        self::assertSame(-50_00, $b->resteAPayer(), 'trop-perçu');
        self::assertNull($b->ecart());
        self::assertNull($b->ecartDixiemes());
    }

    public function testUneFactureAuDessusDuDevisLEmporte(): void
    {
        $devis = $this->ligne(NatureLigne::Devis, 1_000, NatureLigne::RETENU);
        self::assertSame(1_200_00, Bilan::calculer(EtatChantier::EnCours, null, [$devis, $this->ligne(NatureLigne::Facture, 1_200, null, $devis->id)])->attendu);
    }

    public function testUneLigneRattacheeAUnDevisNonRetenuCompteSansDevis(): void
    {
        $devis = $this->ligne(NatureLigne::Devis, 1_000, NatureLigne::REFUSE);
        self::assertSame(250_00, Bilan::calculer(EtatChantier::EnCours, null, [$devis, $this->ligne(NatureLigne::Facture, 250, null, $devis->id)])->attendu);
    }

    public function testTotalDePlusieursChantiers(): void
    {
        $avec = Bilan::calculer(EtatChantier::Termine, 1_000_00, [$this->ligne(NatureLigne::Facture, 1_100)]);
        $sans = Bilan::calculer(EtatChantier::EnCours, null, [$this->ligne(NatureLigne::Facture, 500), $this->ligne(NatureLigne::Paiement, 200)]);
        $total = Bilan::total([$avec, $sans]);
        self::assertSame([1_600_00, 200_00, 1_400_00], [$total->attendu, $total->paye, $total->resteAPayer()]);
        self::assertSame(100_00, $total->ecart(), 'écart sur les seuls chantiers qui ont un budget');
        self::assertSame(100, $total->ecartDixiemes());
        self::assertSame(0, Bilan::total([])->attendu);
        self::assertNull(Bilan::total([$sans])->ecart());
    }
}
