<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Modules\Maison_patrimoine\Domain\Echeance;
use Blobora\Modules\Maison_patrimoine\Domain\EtatEntretien;
use Blobora\Modules\Maison_patrimoine\Domain\EtatGarantie;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EntretienDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\GarantieDepot;

/** Échéances calculées des équipements (SPECIFICATION §6) : fiche, liste, vue d'ensemble et « À faire ». */
final class SuiviEquipements
{
    public function __construct(
        private readonly GarantieDepot $garanties,
        private readonly EntretienDepot $entretiens,
    ) {
    }

    /** @return list<array<string, mixed>> avec `fin` et `etat`, par date de fin */
    public function garanties(?int $equipementId = null): array
    {
        $jour = Saisie::aujourdhui();
        $garanties = array_map(static function (array $g) use ($jour): array {
            $fin = Echeance::ajouterMois((string) $g['debut'], (int) $g['duree_mois']);

            return $g + ['fin' => $fin, 'etat' => EtatGarantie::calculer((string) $g['debut'], $fin, $jour)->value];
        }, $this->garanties->liste($equipementId));
        usort($garanties, static fn (array $a, array $b): int => $a['fin'] <=> $b['fin']);

        return $garanties;
    }

    /** @return list<array<string, mixed>> avec `prochaine` et `etat`, par prochaine date, sans date à la fin */
    public function entretiens(?int $equipementId = null): array
    {
        $entretiens = array_map(self::avecEcheance(...), $this->entretiens->liste($equipementId));
        usort($entretiens, static fn (array $a, array $b): int => ($a['prochaine'] ?? '9999') <=> ($b['prochaine'] ?? '9999'));

        return $entretiens;
    }

    /**
     * @param array<string, mixed> $m entretien
     *
     * @return array<string, mixed>
     */
    public static function avecEcheance(array $m): array
    {
        $prochaine = EtatEntretien::prochaine($m['derniere'], $m['date_pose'], (int) $m['frequence_mois']);

        return $m + ['prochaine' => $prochaine, 'etat' => EtatEntretien::calculer($prochaine, Saisie::aujourdhui())->value];
    }

    /**
     * Entretiens en retard ou dus dans les 15 jours, garanties qui finissent dans les 60 jours.
     *
     * @return array{entretiens: list<array<string, mixed>>, garanties: list<array<string, mixed>>}
     */
    public function aPrevoir(): array
    {
        return [
            'entretiens' => array_values(array_filter($this->entretiens(), static fn (array $m): bool => \in_array($m['etat'], [EtatEntretien::EnRetard->value, EtatEntretien::Bientot->value], true))),
            'garanties' => array_values(array_filter($this->garanties(), static fn (array $g): bool => EtatGarantie::Bientot->value === $g['etat'])),
        ];
    }

    /**
     * Pour la liste : premier entretien à venir et garantie la plus longue de chaque équipement.
     *
     * @return array<int, array{entretien?: array<string, mixed>, garantie?: array<string, mixed>}>
     */
    public function resumes(): array
    {
        $resumes = [];
        foreach ($this->entretiens() as $m) {
            $resumes[(int) $m['equipement_id']]['entretien'] ??= $m;
        }
        foreach ($this->garanties() as $g) {
            $resumes[(int) $g['equipement_id']]['garantie'] = $g;
        }

        return $resumes;
    }
}
