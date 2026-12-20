<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/**
 * Journée effective d'un enfant (SPECIFICATION §4.3) : les créneaux de la semaine type qui
 * ont lieu ce jour-là, modifiés par les signalements. Heures d'arrivée et de sortie
 * calculées, jamais enregistrées.
 */
final class JourneeScolaire
{
    public const NORMAL = 'normal';

    public const SUPPRIME = 'supprime';

    public const DEPLACE = 'deplace';

    /**
     * @param list<array{debut: string, fin: string}&array<string, mixed>>                                                               $creneaux     créneaux qui ont lieu ce jour, triés par début
     * @param list<array{type: string, debut: ?string, fin: ?string, arrivee: ?string, sortie: ?string}&array<string, mixed>> $signalements dans l'ordre de saisie
     *
     * @return array{creneaux: list<array<string, mixed>>, arrivee: ?string, sortie: ?string, pas_de_cours: bool}
     */
    public static function calculer(array $creneaux, array $signalements): array
    {
        $pasDeCours = false;
        $resultat = [];
        foreach ($creneaux as $c) {
            $statut = self::NORMAL;
            foreach ($signalements as $s) {
                $type = TypeSignalement::from((string) $s['type']);
                if (!self::concerne($type, $s, (string) $c['debut'], (string) $c['fin'])) {
                    continue;
                }
                if ($type->supprime()) {
                    $statut = self::SUPPRIME;
                    break;
                }
                $statut = self::DEPLACE;
            }
            $resultat[] = $c + ['statut' => $statut];
        }
        foreach ($signalements as $s) {
            $pasDeCours = $pasDeCours || TypeSignalement::PasDeCours->value === $s['type'];
        }

        $restants = array_values(array_filter($resultat, static fn (array $c): bool => self::SUPPRIME !== $c['statut']));
        $arrivee = [] === $restants ? null : Horaire::lire((string) $restants[0]['debut']);
        $sortie = null;
        foreach ($restants as $c) {
            $fin = Horaire::lire((string) $c['fin']);
            if (null === $sortie || Horaire::minutes((string) $fin) > Horaire::minutes($sortie)) {
                $sortie = $fin;
            }
        }
        // Une heure d'arrivée ou de sortie annoncée l'emporte (le dernier signalement qui en donne une).
        if (!$pasDeCours) {
            foreach ($signalements as $s) {
                $arrivee = Horaire::lire($s['arrivee'] ?? null) ?? $arrivee;
                $sortie = Horaire::lire($s['sortie'] ?? null) ?? $sortie;
            }
        }

        return ['creneaux' => $resultat, 'arrivee' => $pasDeCours ? null : $arrivee, 'sortie' => $pasDeCours ? null : $sortie, 'pas_de_cours' => $pasDeCours];
    }

    /** @param array<string, mixed> $s */
    private static function concerne(TypeSignalement $type, array $s, string $debut, string $fin): bool
    {
        $sDebut = Horaire::lire($s['debut'] ?? null);
        $sFin = Horaire::lire($s['fin'] ?? null);
        if ($type->journeeEntiere() || null === $sDebut || null === $sFin) {
            return true;
        }

        return Horaire::chevauchent($sDebut, $sFin, $debut, $fin);
    }
}
