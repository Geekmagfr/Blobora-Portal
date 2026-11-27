<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Domain;

/**
 * Traduit encaissements, remises et annulations en écritures (§7.4) : la même
 * traduction sert à l'export comptable CSV (§7.6) et, plus tard, à Paheko.
 * Une annulation donne l'écriture inverse, avec la pièce suivie de « -ANNUL ».
 */
final class GenerateurEcritures
{
    public const SUFFIXE_ANNULATION = '-ANNUL';

    public const COMPTE_INCONNU = '?';

    /**
     * @param array<string, string> $comptesMoyens moyen => compte (cheque, virement, helloasso) ; espèces : compte de la caisse
     */
    public function __construct(private readonly array $comptesMoyens, private readonly string $compteBanque)
    {
    }

    /** @return list<Ecriture> l'encaissement, puis son annulation s'il est annulé */
    public function pourEncaissement(Encaissement $e, ?string $compteNature, ?string $compteCaisse, ?string $nomPayeur): array
    {
        $debit = Moyen::Especes === $e->moyen ? ($compteCaisse ?? '') : ($this->comptesMoyens[$e->moyen->value] ?? '');
        $libelle = $e->natureLibelle.(null === $nomPayeur ? '' : ' — '.$nomPayeur);
        $ecriture = new Ecriture($e->date, $e->numero, Ecriture::RECETTE, $libelle, self::compte($debit), self::compte($compteNature), $e->montantCentimes,
            $e->moyen->value, $e->caisseLibelle, $e->chequeNumero);
        if (!$e->estAnnule()) {
            return [$ecriture];
        }
        \assert(null !== $e->annuleLe);

        return [$ecriture, new Ecriture(self::jour($e->annuleLe), $e->numero.self::SUFFIXE_ANNULATION, Ecriture::RECETTE,
            'Annulation '.$e->numero.' — '.(string) $e->motifAnnulation, $ecriture->credit, $ecriture->debit, $e->montantCentimes, $e->moyen->value, $e->caisseLibelle, $e->chequeNumero)];
    }

    /**
     * Remise : de la caisse (espèces) et des chèques à encaisser vers la banque,
     * une écriture par moyen présent.
     *
     * @param array<string, int> $totauxParMoyen especes|cheque => centimes
     *
     * @return list<Ecriture>
     */
    public function pourRemise(Remise $r, array $totauxParMoyen, ?string $compteCaisse): array
    {
        $ecritures = [];
        $deux = ($totauxParMoyen[Moyen::Especes->value] ?? 0) > 0 && ($totauxParMoyen[Moyen::Cheque->value] ?? 0) > 0;
        foreach ([Moyen::Especes, Moyen::Cheque] as $moyen) {
            $total = $totauxParMoyen[$moyen->value] ?? 0;
            if ($total <= 0) {
                continue;
            }
            $source = Moyen::Especes === $moyen ? $compteCaisse : ($this->comptesMoyens[Moyen::Cheque->value] ?? null);
            // Deux moyens dans la même remise : une pièce chacun (REM-…-ESP, REM-…-CHQ).
            $piece = $r->numero.($deux ? (Moyen::Especes === $moyen ? '-ESP' : '-CHQ') : '');
            $ecritures[] = new Ecriture($r->date, $piece, Ecriture::VIREMENT, 'Remise '.$r->numero.(null === $r->reference ? '' : ' ('.$r->reference.')'),
                self::compte($this->compteBanque), self::compte($source), $total, $moyen->value, $r->caisseLibelle);
        }
        if (!$r->estAnnulee()) {
            return $ecritures;
        }
        \assert(null !== $r->annuleLe);
        foreach ($ecritures as $e) {
            $ecritures[] = new Ecriture(self::jour($r->annuleLe), $e->piece.self::SUFFIXE_ANNULATION, Ecriture::VIREMENT, 'Annulation '.$e->piece.' — '.(string) $r->motifAnnulation,
                $e->credit, $e->debit, $e->montantCentimes, $e->moyen, $e->caisse);
        }

        return $ecritures;
    }

    private static function compte(?string $compte): string
    {
        return null === $compte || '' === $compte ? self::COMPTE_INCONNU : $compte;
    }

    private static function jour(\DateTimeImmutable $instant): \DateTimeImmutable
    {
        return $instant->setTime(0, 0);
    }
}
