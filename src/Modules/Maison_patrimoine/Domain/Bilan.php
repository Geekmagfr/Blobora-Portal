<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Totaux d'un chantier (SPECIFICATION §4.4.2), en centimes.
 *
 * - Facturé = factures − avoirs.
 * - Coût attendu = par devis retenu, le facturé lié si le devis est soldé, sinon le plus
 *   grand du devis et du facturé lié ; plus le facturé sans devis.
 * - Chantier abandonné : par devis retenu, puis pour les lignes sans devis, le facturé
 *   s'il existe une facture, sinon le payé (acompte versé sans facture).
 * - Reste à payer = coût attendu − payé ; négatif, c'est un trop-perçu par l'artisan.
 * - Coût net = coût attendu − aides perçues ; les aides accordées sont comptées à part.
 */
final readonly class Bilan
{
    private function __construct(
        public int $facture,
        public int $attendu,
        public int $paye,
        public int $aidesPercues,
        public int $aidesAttendues,
        /** Somme des budgets saisis, ou null si aucun ne l'est. */
        public ?int $budget,
        /** Coût attendu des seuls chantiers qui ont un budget. */
        private int $attenduBudgete,
    ) {
    }

    /** @param list<Ligne> $lignes */
    public static function calculer(EtatChantier $etat, ?int $budget, array $lignes): self
    {
        $groupes = [0 => self::groupe()];
        foreach ($lignes as $l) {
            if ($l->estDevisRetenu()) {
                $groupes[$l->id] = ['devis' => $l->montant, 'solde' => $l->solde] + self::groupe();
            }
        }
        $percues = 0;
        $attendues = 0;
        foreach ($lignes as $l) {
            // Une ligne rattachée à un devis qui n'est plus retenu compte sans devis.
            $cle = null !== $l->devisId && isset($groupes[$l->devisId]) ? $l->devisId : 0;
            switch ($l->nature) {
                case NatureLigne::Facture:
                    $groupes[$cle]['facture'] += $l->montant;
                    $groupes[$cle]['a_facture'] = true;
                    break;
                case NatureLigne::Avoir:
                    $groupes[$cle]['facture'] -= $l->montant;
                    break;
                case NatureLigne::Paiement:
                    $groupes[$cle]['paye'] += $l->montant;
                    break;
                case NatureLigne::Aide:
                    $percues += NatureLigne::PERCUE === $l->etat ? $l->montant : 0;
                    $attendues += NatureLigne::ACCORDEE === $l->etat ? $l->montant : 0;
                    break;
                case NatureLigne::Devis:
                    break;
            }
        }
        $attendu = 0;
        foreach ($groupes as $g) {
            $attendu += match (true) {
                EtatChantier::Abandonne === $etat => $g['a_facture'] ? $g['facture'] : $g['paye'],
                null === $g['devis'] || $g['solde'] => $g['facture'],
                default => max($g['devis'], $g['facture']),
            };
        }

        return new self(array_sum(array_column($groupes, 'facture')), $attendu, array_sum(array_column($groupes, 'paye')), $percues, $attendues, $budget, null === $budget ? 0 : $attendu);
    }

    /** @param list<self> $bilans */
    public static function total(array $bilans): self
    {
        $somme = static fn (string $champ): int => array_sum(array_map(static fn (self $b): int => (int) $b->{$champ}, $bilans));
        $budgets = array_filter(array_map(static fn (self $b): ?int => $b->budget, $bilans), static fn (?int $b): bool => null !== $b);

        return new self($somme('facture'), $somme('attendu'), $somme('paye'), $somme('aidesPercues'), $somme('aidesAttendues'), [] === $budgets ? null : array_sum($budgets), $somme('attenduBudgete'));
    }

    public function resteAPayer(): int
    {
        return $this->attendu - $this->paye;
    }

    public function net(): int
    {
        return $this->attendu - $this->aidesPercues;
    }

    /** Coût net une fois reçues les aides accordées : toujours présenté à part. */
    public function netApresAides(): int
    {
        return $this->net() - $this->aidesAttendues;
    }

    /** Coût attendu − budget, ou null sans budget (au total : sur les seuls chantiers qui en ont un). */
    public function ecart(): ?int
    {
        return null === $this->budget ? null : $this->attenduBudgete - $this->budget;
    }

    /** Écart en dixièmes de pour cent du budget. */
    public function ecartDixiemes(): ?int
    {
        $ecart = $this->ecart();

        return null === $ecart || null === $this->budget || $this->budget <= 0 ? null : Montant::dixiemesDePourCent($ecart, $this->budget);
    }

    /** @return array{devis: ?int, solde: bool, facture: int, a_facture: bool, paye: int} */
    private static function groupe(): array
    {
        return ['devis' => null, 'solde' => false, 'facture' => 0, 'a_facture' => false, 'paye' => 0];
    }
}
