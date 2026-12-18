<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Échéances en vigueur d'un crédit et indicateurs à une date (SPECIFICATION §9.1, §9.2).
 *
 * Pour une nature donnée, chaque échéancier vaut de sa date d'effet jusqu'à la veille de la date
 * d'effet du suivant : un remboursement anticipé ou une renégociation ne change pas le passé.
 * Prêt et assurance séparée s'additionnent par date. Une échéance est supposée payée dès que sa
 * date est passée ou du jour.
 */
final class EcheancierCredit
{
    /**
     * @param list<array{nature: string, date_effet: string, lignes: list<LigneEcheance>}> $echeanciers
     *
     * @return list<LigneEcheance> par date croissante, montants additionnés par date
     */
    public static function enVigueur(array $echeanciers): array
    {
        $parDate = [];
        foreach (self::retenues($echeanciers) as $l) {
            $p = $parDate[$l->date] ?? null;
            $parDate[$l->date] = null === $p ? $l : new LigneEcheance($l->date, $p->capital + $l->capital, $p->interets + $l->interets, $p->assurance + $l->assurance,
                $p->restantDu ?? $l->restantDu, $p->numero ?? $l->numero);
        }
        ksort($parDate);

        return array_values($parDate);
    }

    /**
     * Capital du prêt amorti par les échéances en vigueur antérieures à une date.
     *
     * @param list<array{nature: string, date_effet: string, lignes: list<LigneEcheance>}> $echeanciers
     */
    public static function capitalAmortiAvant(array $echeanciers, string $date): int
    {
        $pret = array_values(array_filter($echeanciers, static fn (array $e): bool => NatureEcheancier::Pret->value === $e['nature']));

        return array_sum(array_map(static fn (LigneEcheance $l): int => $l->date < $date ? $l->capital : 0, self::retenues($pret)));
    }

    /**
     * @param list<LigneEcheance> $lignes échéances en vigueur
     *
     * @return array{paye: array{capital: int, interets: int, assurance: int, total: int}, du: array{capital: int, interets: int, assurance: int, total: int},
     *     payees: int, restantes: int, derniere: ?string, termine: bool, rebours: ?array{annees: int, mois: int, jours: int}}
     */
    public static function indicateurs(array $lignes, string $aujourdhui): array
    {
        $vide = ['capital' => 0, 'interets' => 0, 'assurance' => 0, 'total' => 0];
        $paye = $vide;
        $du = $vide;
        $payees = 0;
        foreach ($lignes as $l) {
            $passee = $l->date <= $aujourdhui;
            $payees += $passee ? 1 : 0;
            foreach (['capital' => $l->capital, 'interets' => $l->interets, 'assurance' => $l->assurance, 'total' => $l->total()] as $cle => $valeur) {
                if ($passee) {
                    $paye[$cle] += $valeur;
                } else {
                    $du[$cle] += $valeur;
                }
            }
        }
        $derniere = [] === $lignes ? null : $lignes[array_key_last($lignes)]->date;

        return [
            'paye' => $paye,
            'du' => $du,
            'payees' => $payees,
            'restantes' => \count($lignes) - $payees,
            'derniere' => $derniere,
            'termine' => null !== $derniere && $derniere <= $aujourdhui,
            'rebours' => null === $derniere || $derniere <= $aujourdhui ? null : self::rebours($aujourdhui, $derniere),
        ];
    }

    /**
     * Années, mois et jours calendaires entre deux dates.
     *
     * @return array{annees: int, mois: int, jours: int}
     */
    public static function rebours(string $du, string $au): array
    {
        $ecart = (new \DateTimeImmutable($du))->diff(new \DateTimeImmutable($au));

        return ['annees' => $ecart->y, 'mois' => $ecart->m, 'jours' => $ecart->d];
    }

    /**
     * @param list<array{nature: string, date_effet: string, lignes: list<LigneEcheance>}> $echeanciers
     *
     * @return list<LigneEcheance> échéances retenues, toutes natures confondues
     */
    private static function retenues(array $echeanciers): array
    {
        usort($echeanciers, static fn (array $a, array $b): int => [$a['nature'], $a['date_effet']] <=> [$b['nature'], $b['date_effet']]);
        $retenues = [];
        foreach ($echeanciers as $i => $e) {
            $suivant = $echeanciers[$i + 1] ?? null;
            $fin = null !== $suivant && $suivant['nature'] === $e['nature'] ? $suivant['date_effet'] : null;
            foreach ($e['lignes'] as $l) {
                if ($l->date >= $e['date_effet'] && (null === $fin || $l->date < $fin)) {
                    $retenues[] = $l;
                }
            }
        }

        return $retenues;
    }
}
