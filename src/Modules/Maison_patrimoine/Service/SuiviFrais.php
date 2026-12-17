<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Modules\Maison_patrimoine\Domain\Echeancier;
use Blobora\Modules\Maison_patrimoine\Domain\Periodicite;
use Blobora\Modules\Maison_patrimoine\Infrastructure\FraisDepot;

/** Lecture des frais fixes : montant en vigueur, prochaine échéance, totaux d'une année (SPECIFICATION §8). */
final class SuiviFrais
{
    public function __construct(
        private readonly FraisDepot $frais,
        private readonly TiersDepot $tiers,
    ) {
    }

    /**
     * Frais hors corbeille, avec leurs totaux de l'année et de la précédente, et les totaux par catégorie.
     *
     * @return array{frais: list<array<string, mixed>>, categories: list<array{libelle: string, total: int, precedent: int}>, total: int, precedent: int}
     */
    public function annee(int $annee, string $aujourdhui): array
    {
        $montants = $this->frais->tousLesMontants();
        $lignes = [];
        $categories = [];
        foreach ($this->frais->tous() as $f) {
            $m = $montants[(int) $f['id']] ?? [];
            $ligne = $f + self::calculs($f, $m, $annee, $aujourdhui);
            $lignes[] = $ligne;
            $cle = (string) $f['categorie'];
            $categories[$cle] ??= ['libelle' => $cle, 'total' => 0, 'precedent' => 0];
            $categories[$cle]['total'] += $ligne['total'];
            $categories[$cle]['precedent'] += $ligne['precedent'];
        }

        return [
            'frais' => $lignes,
            'categories' => array_values($categories),
            'total' => array_sum(array_column($lignes, 'total')),
            'precedent' => array_sum(array_column($lignes, 'precedent')),
        ];
    }

    /**
     * Fiche d'un frais : montants (le premier est le montant initial), échéances et total de l'année.
     *
     * @param array<string, mixed> $f
     *
     * @return array<string, mixed>
     */
    public function fiche(array $f, int $annee, string $aujourdhui): array
    {
        $montants = $this->frais->montants((int) $f['id']);

        return self::calculs($f, $montants, $annee, $aujourdhui) + [
            'montants' => $montants,
            'echeances' => Echeancier::echeances((string) $f['premiere_echeance'], Periodicite::from((string) $f['periodicite']), self::fin($f), $montants, $annee.'-01-01', $annee.'-12-31'),
            'tiers' => null === $f['tiers_id'] ? null : $this->tiers->nomDe((int) $f['tiers_id']),
        ];
    }

    /**
     * @param array<string, mixed> $f
     * @param list<array{id: int, date_effet: string, centimes: int}> $montants
     *
     * @return array{montant_actuel: ?int, prochaine: ?string, total: int, precedent: int, resilie: bool}
     */
    private static function calculs(array $f, array $montants, int $annee, string $aujourdhui): array
    {
        $premiere = (string) $f['premiere_echeance'];
        $periodicite = Periodicite::from((string) $f['periodicite']);
        $fin = self::fin($f);
        $prochaine = Echeancier::prochaine($premiere, $periodicite, $fin, $aujourdhui);

        return [
            // Montant en vigueur aujourd'hui ; avant la première date d'effet, celui qui s'appliquera d'abord.
            'montant_actuel' => Echeancier::montantA($montants, $aujourdhui) ?? ($montants[0]['centimes'] ?? null),
            'prochaine' => $prochaine,
            'total' => Echeancier::total($premiere, $periodicite, $fin, $montants, $annee.'-01-01', $annee.'-12-31'),
            'precedent' => Echeancier::total($premiere, $periodicite, $fin, $montants, ($annee - 1).'-01-01', ($annee - 1).'-12-31'),
            'resilie' => null === $prochaine,
        ];
    }

    /** @param array<string, mixed> $f */
    private static function fin(array $f): ?string
    {
        return null === $f['fin'] ? null : (string) $f['fin'];
    }
}
