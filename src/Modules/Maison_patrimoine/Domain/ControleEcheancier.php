<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Contrôles d'un échéancier de prêt avant son enregistrement (SPECIFICATION §9.1) : la somme du
 * capital amorti égale le capital attendu, et le capital restant dû est cohérent ligne à ligne,
 * à 1 € près. Un écart n'interdit pas l'import : il est montré et doit être confirmé.
 */
final class ControleEcheancier
{
    public const TOLERANCE = 100;

    /** Écarts de ligne rapportés au plus. */
    private const LIGNES_MAX = 5;

    /**
     * @param list<LigneEcheance> $lignes échéances qui prendront effet
     * @param int $attendu capital restant dû avant la première de ces échéances, en centimes
     *
     * @return list<array{cle: string, parametres: array<string, int|string>}> écarts (centimes)
     */
    public static function ecarts(array $lignes, int $attendu): array
    {
        $ecarts = [];
        $somme = array_sum(array_map(static fn (LigneEcheance $l): int => $l->capital, $lignes));
        if (abs($somme - $attendu) > self::TOLERANCE) {
            $ecarts[] = ['cle' => 'capital', 'parametres' => ['somme' => $somme, 'attendu' => $attendu]];
        }
        $restant = $attendu;
        $signales = 0;
        foreach ($lignes as $l) {
            $restant -= $l->capital;
            if (null === $l->restantDu) {
                continue;
            }
            if (abs($l->restantDu - $restant) > self::TOLERANCE && $signales < self::LIGNES_MAX) {
                $ecarts[] = ['cle' => 'restant', 'parametres' => ['date' => $l->date, 'lu' => $l->restantDu, 'calcule' => $restant]];
                ++$signales;
            }
            // Chaque ligne se contrôle à partir de la précédente telle que la banque l'écrit : un écart ne se répercute pas.
            $restant = $l->restantDu;
        }

        return $ecarts;
    }
}
