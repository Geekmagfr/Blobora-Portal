<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Modules\Maison_patrimoine\Domain\ConsommationJournaliere;
use Blobora\Modules\Maison_patrimoine\Domain\Fluide;
use Blobora\Modules\Maison_patrimoine\Domain\GrilleTarifs;
use Blobora\Modules\Maison_patrimoine\Domain\ModeReleve;
use Blobora\Modules\Maison_patrimoine\Domain\OptionTarifaire;
use Blobora\Modules\Maison_patrimoine\Domain\PeriodesTableau;
use Blobora\Modules\Maison_patrimoine\Domain\Quantite;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CompteurDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\TarifDepot;

/**
 * Tableau de bord quotidien (SPECIFICATION §10.1) : par fluide, aujourd'hui, hier, mois en cours
 * et même période de l'an passé. Un jour n'est compté que si tous les compteurs actifs du fluide
 * le connaissent ; une période sans aucun jour connu est « Pas de relevé », jamais zéro.
 * L'autoconsommation est la production moins l'injection, les jours où les deux sont connues.
 * La valeur en euros n'est calculée que sur demande (permission `finances`), avec le tarif en
 * vigueur chaque jour ; sans tarif pour un jour compté, elle n'est pas donnée.
 */
final class SuiviReleves
{
    public const AUTOCONSOMMATION = 'autoconsommation';

    public function __construct(
        private readonly CompteurDepot $compteurs,
        private readonly TarifDepot $tarifs,
    ) {
    }

    /**
     * @return list<array{cle: string, unite: string, periodes: array<string, array{quantite: ?int, connus: int, total: int, euros: ?int}>}>
     */
    public function tableauDeBord(string $aujourdhui, bool $euros): array
    {
        $periodes = PeriodesTableau::depuis($aujourdhui);
        $plages = [[min($periodes['hier'][0], $periodes['mois'][0]), $aujourdhui], $periodes['an_passe']];
        $tarifs = $euros ? $this->tarifs->tous() : [];
        // Par fluide et unité : jour => [quantité, centimes ou null], null si un compteur ne le connaît pas.
        $groupes = [];
        foreach ($this->compteurs->tous(true) as $c) {
            $cle = $c['fluide'].'/'.$c['unite'];
            $fluide = Fluide::from((string) $c['fluide']);
            $energie = $fluide->energie((string) $c['unite']);
            $option = OptionTarifaire::from((string) $c['option_tarifaire']);
            $jours = [];
            foreach ($plages as [$du, $au]) {
                $releves = $this->compteurs->relevesAutourDe((int) $c['id'], $du, $au);
                $jours += ConsommationJournaliere::parJour(ModeReleve::from((string) $c['mode']), $releves, $du, $au);
            }
            $valeurs = [];
            foreach ($jours as $date => $q) {
                $prix = null === $q || null === $energie || !$euros ? null : GrilleTarifs::enVigueur($tarifs, $energie, $option, $date)['prix'] ?? null;
                $valeurs[$date] = null === $q ? null : [$q, null === $prix ? null : Quantite::valeur($q, (int) $prix)];
            }
            $groupes[$cle] = ['fluide' => (string) $c['fluide'], 'unite' => (string) $c['unite'], 'jours' => self::additionner($groupes[$cle]['jours'] ?? null, $valeurs)];
        }
        $production = $groupes[Fluide::SolaireProduction->value.'/kwh']['jours'] ?? null;
        $injection = $groupes[Fluide::SolaireInjection->value.'/kwh']['jours'] ?? null;
        if (null !== $production && null !== $injection) {
            $auto = [];
            foreach ($production as $date => $p) {
                $i = $injection[$date] ?? null;
                $auto[$date] = null === $p || null === $i ? null : [$p[0] - $i[0], null];
            }
            $groupes[self::AUTOCONSOMMATION] = ['fluide' => self::AUTOCONSOMMATION, 'unite' => 'kwh', 'jours' => $auto];
        }
        uksort($groupes, static fn (string $a, string $b): int => self::rang($a) <=> self::rang($b) ?: $a <=> $b);

        $lignes = [];
        foreach ($groupes as $g) {
            $lignes[] = ['cle' => $g['fluide'], 'unite' => $g['unite'], 'periodes' => array_map(fn (array $p): array => $this->periode($g['jours'], $p[0], $p[1], $euros), $periodes)];
        }

        return $lignes;
    }

    /**
     * Consommation par jour d'un compteur sur une plage.
     *
     * @param array<string, mixed> $c
     *
     * @return array<string, ?int>
     */
    public function parJour(array $c, string $du, string $au): array
    {
        return ConsommationJournaliere::parJour(ModeReleve::from((string) $c['mode']), $this->compteurs->relevesAutourDe((int) $c['id'], $du, $au), $du, $au);
    }

    /**
     * @param array<string, ?array{0: int, 1: ?int}>|null $somme
     * @param array<string, ?array{0: int, 1: ?int}> $ajout
     *
     * @return array<string, ?array{0: int, 1: ?int}>
     */
    private static function additionner(?array $somme, array $ajout): array
    {
        if (null === $somme) {
            return $ajout;
        }
        foreach ($ajout as $date => $v) {
            $s = $somme[$date] ?? null;
            $somme[$date] = null === $s || null === $v ? null : [$s[0] + $v[0], null === $s[1] || null === $v[1] ? null : $s[1] + $v[1]];
        }

        return $somme;
    }

    /**
     * @param array<string, ?array{0: int, 1: ?int}> $jours
     *
     * @return array{quantite: ?int, connus: int, total: int, euros: ?int}
     */
    private function periode(array $jours, string $du, string $au, bool $euros): array
    {
        $quantite = 0;
        $centimes = 0;
        $connus = 0;
        $valorise = $euros;
        for ($d = new \DateTimeImmutable($du), $fin = new \DateTimeImmutable($au); $d <= $fin; $d = $d->modify('+1 day')) {
            $v = $jours[$d->format('Y-m-d')] ?? null;
            if (null === $v) {
                continue;
            }
            ++$connus;
            $quantite += $v[0];
            if (null === $v[1]) {
                $valorise = false;
            } else {
                $centimes += $v[1];
            }
        }

        return ['quantite' => 0 === $connus ? null : $quantite, 'connus' => $connus, 'total' => PeriodesTableau::jours($du, $au), 'euros' => $valorise && $connus > 0 ? $centimes : null];
    }

    private static function rang(string $cle): int
    {
        $ordre = ['electricite', 'gaz', 'eau', 'solaire_production', 'solaire_injection', self::AUTOCONSOMMATION];
        $position = array_search(explode('/', $cle)[0], $ordre, true);

        return false === $position ? 99 : $position;
    }
}
