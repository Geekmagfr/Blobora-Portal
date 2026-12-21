<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Service;

use Blobora\Modules\Coparentalite\Domain\CalculateurCalendrier;
use Blobora\Modules\Coparentalite\Domain\CalendrierScolaireOfficiel;
use Blobora\Modules\Coparentalite\Domain\JourCalcule;
use Blobora\Modules\Coparentalite\Domain\JoursFeriesFrance;
use Blobora\Modules\Coparentalite\Domain\MotifGarde;
use Blobora\Modules\Coparentalite\Domain\PartageVacances;

/** Produit un instantané RFC 5545 du calendrier de résidence, sans notes d'échange. */
final class ExportateurIcs
{
    public function __construct(
        private readonly CalculateurCalendrier $calculateur,
        private readonly CalendrierScolaireOfficiel $calendriers,
        private readonly PartageVacances $partageVacances,
        private readonly JoursFeriesFrance $feries,
    ) {
    }

    /**
     * @param array<string, mixed> $planning
     * @param array<string, string> $exceptions date ISO => parent a/b
     */
    public function exporter(int $enfantId, array $planning, int $annee, array $exceptions = [], bool $inclureNomEnfant = false, ?string $nomEnfant = null): string
    {
        if ($annee < 1900 || $annee > 2200) {
            throw new \InvalidArgumentException('Année hors limites.');
        }
        $motif = MotifGarde::depuisTableau($planning['motif']);
        $zone = new \DateTimeZone($motif->zone);
        $du = new \DateTimeImmutable(sprintf('%04d-01-01', $annee), $zone);
        $au = new \DateTimeImmutable(sprintf('%04d-12-31', $annee), $zone);
        // Le jour précédent fournit le parent sortant d'un passage le 1er janvier.
        $jours = $this->calculateur->calculer($motif, $du->modify('-1 day'), $au);
        $periodes = [];
        foreach ([$annee - 1, $annee, $annee + 1] as $anneeScolaire) {
            try {
                array_push($periodes, ...$this->calendriers->periodes((string) $planning['zone_scolaire'], $anneeScolaire));
            } catch (\OutOfBoundsException) {
                // L'année scolaire n'est pas encore publiée dans le référentiel embarqué.
            }
        }
        $jours = $this->partageVacances->appliquer($jours, $periodes, $planning['vacances'] ?? ['mode' => 'aucun', 'parent_debut' => 'a']);
        $jours = $this->calculateur->appliquerExceptions($jours, $exceptions);

        $evenements = [];
        // L'identité des événements dépend de l'enfant et de leur clé stable,
        // jamais de l'instantané complet du planning qui change après un échange.
        $empreinte = hash('sha256', 'enfant:'.$enfantId);
        $debutPlage = null;
        $finPlage = null;
        $parentPlage = null;
        foreach ($jours as $i => $jour) {
            if ($jour->date < $du) {
                continue;
            }
            if (!$jour->connu || null === $jour->parentNuit) {
                $this->ajouterPlage($evenements, $debutPlage, $finPlage, $parentPlage, $planning, $empreinte, $inclureNomEnfant ? $nomEnfant : null);
                $debutPlage = $finPlage = $parentPlage = null;
                continue;
            }
            $date = $jour->date->format('Y-m-d');
            if (null !== $parentPlage && $parentPlage !== $jour->parentNuit) {
                $this->ajouterPlage($evenements, $debutPlage, $finPlage, $parentPlage, $planning, $empreinte, $inclureNomEnfant ? $nomEnfant : null);
                $debutPlage = $date;
                $parentPlage = $jour->parentNuit;
            } elseif (null === $parentPlage) {
                $debutPlage = $date;
                $parentPlage = $jour->parentNuit;
            }
            $finPlage = (new \DateTimeImmutable($date, $zone))->modify('+1 day')->format('Y-m-d');

            // Une transition de parent signale un passage, y compris à 00:00.
            $precedent = $i > 0 ? $jours[$i - 1]->parentNuit : null;
            if (null !== $precedent && $precedent !== $jour->parentNuit) {
                $heure = $this->heurePassage($motif, $jour->date, $precedent, $jour->parentNuit);
                $local = new \DateTimeImmutable($date.' '.$heure, $zone);
                $utc = $local->setTimezone(new \DateTimeZone('UTC'));
                $parentAvant = 'a' === $precedent ? (string) $planning['parent_a_libelle'] : (string) $planning['parent_b_libelle'];
                $parentApres = 'a' === $jour->parentNuit ? (string) $planning['parent_a_libelle'] : (string) $planning['parent_b_libelle'];
                $lieu = trim((string) ($planning['lieu_passage'] ?? ''));
                $details = 'Passage de '.$parentAvant.' vers '.$parentApres.('' !== $lieu ? ' — '.$lieu : '');
                $evenements[] = $this->evenementHoraire($empreinte, $date, $utc, $details, $lieu);
            }
        }
        $this->ajouterPlage($evenements, $debutPlage, $finPlage, $parentPlage, $planning, $empreinte, $inclureNomEnfant ? $nomEnfant : null);

        $finAnnee = $du->modify('+1 year');
        foreach ($periodes as $periode) {
            if ($periode->reprise <= $du || $periode->debut >= $finAnnee) {
                continue;
            }
            $debut = $periode->debut < $du ? $du : $periode->debut;
            $fin = $periode->reprise > $finAnnee ? $finAnnee : $periode->reprise;
            $evenements[] = $this->evenementJournee($empreinte, 'vacances-'.$debut->format('Y-m-d').'-'.$periode->zone.'-'.$periode->nom,
                $debut->format('Y-m-d'), $fin->format('Y-m-d'), 'Vacances scolaires — '.$periode->nom.' (zone '.$periode->zone.')', null);
        }
        foreach ($this->feries->pourAnnee($annee, (string) ($planning['departement'] ?? '') ?: null) as $ferie) {
            $date = $ferie->date->format('Y-m-d');
            $evenements[] = $this->evenementJournee($empreinte, 'ferie-'.$date, $date, (new \DateTimeImmutable($date, $zone))->modify('+1 day')->format('Y-m-d'), 'Jour férié — '.$ferie->libelle, null);
        }

        $contenu = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Blobora//Coparentalite//FR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-TIMEZONE:'.$motif->zone];
        foreach ($evenements as $evenement) {
            array_push($contenu, ...$evenement);
        }
        $contenu[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::plier(...), $contenu))."\r\n";
    }

    /**
     * @param list<list<string>> $evenements
     * @param array<string, mixed> $planning
     */
    private function ajouterPlage(array &$evenements, ?string $debut, ?string $fin, ?string $parent, array $planning, string $empreinte, ?string $nomEnfant): void
    {
        if (null === $debut || null === $fin || null === $parent) {
            return;
        }
        $libelle = 'a' === $parent ? (string) $planning['parent_a_libelle'] : (string) $planning['parent_b_libelle'];
        $resume = 'Garde — chez '.$libelle;
        if (null !== $nomEnfant && '' !== trim($nomEnfant)) {
            $resume .= ' — '.trim($nomEnfant);
        }
        $evenements[] = $this->evenementJournee($empreinte, 'garde-'.$debut.'-'.$parent, $debut, $fin, $resume, (string) ($planning['lieu_passage'] ?? '') ?: null);
    }

    /** @return list<string> */
    private function evenementJournee(string $empreinte, string $cle, string $debut, string $fin, string $resume, ?string $lieu): array
    {
        $lignes = ['BEGIN:VEVENT', 'UID:'.hash('sha256', $empreinte.'|'.$cle).'@coparentalite.blobora', 'DTSTAMP:'.gmdate('Ymd\THis\Z'), 'DTSTART;VALUE=DATE:'.str_replace('-', '', $debut), 'DTEND;VALUE=DATE:'.str_replace('-', '', $fin), 'SUMMARY:'.self::echapper($resume)];
        if (null !== $lieu && '' !== trim($lieu)) {
            $lignes[] = 'LOCATION:'.self::echapper($lieu);
        }
        $lignes[] = 'END:VEVENT';

        return $lignes;
    }

    /** @return list<string> */
    private function evenementHoraire(string $empreinte, string $date, \DateTimeImmutable $utc, string $resume, string $lieu): array
    {
        $lignes = ['BEGIN:VEVENT', 'UID:'.hash('sha256', $empreinte.'|passage-'.$date).'@coparentalite.blobora', 'DTSTAMP:'.gmdate('Ymd\THis\Z'), 'DTSTART:'.$utc->format('Ymd\THis\Z'), 'SUMMARY:'.self::echapper($resume)];
        if ('' !== trim($lieu)) {
            $lignes[] = 'LOCATION:'.self::echapper($lieu);
        }
        $lignes[] = 'END:VEVENT';

        return $lignes;
    }

    private function heurePassage(MotifGarde $motif, \DateTimeImmutable $date, ?string $precedent, ?string $suivant): string
    {
        $index = (int) $motif->dateDepart->setTimezone(new \DateTimeZone($motif->zone))->setTime(0, 0)->diff($date->setTime(0, 0))->format('%r%a');
        if ($index <= 0 || null === $precedent || null === $suivant) {
            return $motif->segments[0]->heurePassage;
        }
        $positionCycle = $index % $motif->dureeCycle();
        if (0 === $positionCycle) {
            return $motif->segments[array_key_last($motif->segments)]->heurePassage;
        }
        $cumul = 0;
        foreach ($motif->segments as $segment) {
            $cumul += $segment->jours;
            if ($cumul === $positionCycle && $segment->parent === $precedent) {
                return $segment->heurePassage;
            }
        }

        return $motif->segments[0]->heurePassage;
    }

    private static function echapper(string $texte): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\r", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'], $texte);
    }

    /** RFC 5545 limite une ligne à 75 octets, pli inclus. */
    private static function plier(string $ligne): string
    {
        $sortie = '';
        $octets = 0;
        foreach (preg_split('//u', $ligne, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $caractere) {
            $taille = strlen($caractere);
            if ($octets + $taille > 75) {
                $sortie .= "\r\n ";
                $octets = 1;
            }
            $sortie .= $caractere;
            $octets += $taille;
        }

        return $sortie;
    }
}
