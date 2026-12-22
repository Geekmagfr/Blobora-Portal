<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Service;

use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Modules\Coparentalite\Domain\MotifGarde;
use Blobora\Modules\Coparentalite\Domain\PartageVacances;
use Blobora\Modules\Coparentalite\Domain\RythmesStandards;
use Blobora\Modules\Coparentalite\Domain\SegmentGarde;
use Blobora\Modules\Coparentalite\Infrastructure\PlanningDepot;

/** Valide l'assistant et écrit le planning avec son entrée de journal dans la même transaction. */
final class GestionPlanning
{
    public function __construct(
        private readonly Connexion $connexion,
        private readonly PlanningDepot $plannings,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly JournalWriter $journal,
        private readonly PartageVacances $partageVacances,
    ) {
    }

    /**
     * @param array<string, mixed> $entree
     *
     * @return array{valeurs: array<string, mixed>|null, erreurs: array<string, string>, parents: list<array{id: int, nom: string}>}
     */
    public function valider(array $entree, Enfant $enfant, Utilisateur $auteur, bool $gestionnaire, int $versionAttendue): array
    {
        $erreurs = [];
        $parents = [];
        foreach ($enfant->comptesRattaches as $id) {
            $utilisateur = $this->utilisateurs->parId($id);
            if (null !== $utilisateur && $utilisateur->actif && !$utilisateur->estAnonymise()) {
                $parents[] = ['id' => $id, 'nom' => $utilisateur->nomAffiche];
            }
        }
        if ([] === $parents) {
            return ['valeurs' => null, 'erreurs' => ['general' => 'coparentalite.erreurs.parents'], 'parents' => []];
        }
        $aId = self::entier($entree['parent_a_compte_id'] ?? null);
        $bId = self::entier($entree['parent_b_compte_id'] ?? null);
        $ids = array_column($parents, 'id');
        if (null === $aId || !\in_array($aId, $ids, true)) {
            $erreurs['parent_a'] = 'coparentalite.erreurs.parent';
        }
        if (null !== $bId && (!\in_array($bId, $ids, true) || $bId === $aId)) {
            $erreurs['parent_b'] = 'coparentalite.erreurs.parent';
        }
        if (!$gestionnaire && !\in_array($auteur->id, [$aId, $bId], true)) {
            $erreurs['general'] = 'coparentalite.erreurs.rattachement';
        }
        $aLibelle = self::texte($entree['parent_a_libelle'] ?? '', 60);
        $bLibelle = self::texte($entree['parent_b_libelle'] ?? '', 60);
        if ('' === $aLibelle) {
            $erreurs['parent_a_libelle'] = 'coparentalite.erreurs.libelle';
        }
        if ('' === $bLibelle) {
            $erreurs['parent_b_libelle'] = 'coparentalite.erreurs.libelle';
        }
        $date = self::date((string) ($entree['date_debut'] ?? ''));
        if (null === $date) {
            $erreurs['date_debut'] = 'coparentalite.erreurs.date';
        }
        $heure = (string) ($entree['heure_passage'] ?? '16:45');
        if (1 !== preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $heure)) {
            $erreurs['heure_passage'] = 'coparentalite.erreurs.heure';
        }
        $zone = strtoupper((string) ($entree['zone_scolaire'] ?? ''));
        if (!\in_array($zone, ['A', 'B', 'C', 'CORSE'], true)) {
            $erreurs['zone_scolaire'] = 'coparentalite.erreurs.zone';
        }
        $departement = strtoupper(trim((string) ($entree['departement'] ?? '')));
        if ('' !== $departement && 1 !== preg_match('/^(?:[0-9]{2,3}|2A|2B)$/D', $departement)) {
            $erreurs['departement'] = 'coparentalite.erreurs.departement';
        }
        $modeVacances = (string) ($entree['vacances_mode'] ?? 'aucun');
        if (!\in_array($modeVacances, ['aucun', 'moitie', 'alternee', 'personnalise'], true)) {
            $erreurs['vacances'] = 'coparentalite.erreurs.vacances';
        }
        $parentVacances = 'b' === ($entree['vacances_parent_debut'] ?? 'a') ? 'b' : 'a';
        try {
            $datesVacances = 'personnalise' === $modeVacances ? $this->partageVacances->analyserDates((string) ($entree['vacances_dates'] ?? '')) : [];
            if ('personnalise' === $modeVacances && [] === $datesVacances) {
                $erreurs['vacances'] = 'coparentalite.erreurs.vacances';
            }
        } catch (\InvalidArgumentException) {
            $datesVacances = [];
            $erreurs['vacances'] = 'coparentalite.erreurs.vacances';
        }
        $lieu = self::texte($entree['lieu_passage'] ?? '', 150);
        $rythme = (string) ($entree['rythme'] ?? 'semaine_semaine');
        $debutParent = 'b' === ($entree['parent_debut'] ?? 'a') ? 'b' : 'a';
        $segments = [];
        $standards = RythmesStandards::tous($heure);
        if (isset($standards[$rythme])) {
            foreach ($standards[$rythme] as $segment) {
                $parent = 'a' === $segment['parent'] ? $debutParent : ('a' === $debutParent ? 'b' : 'a');
                $segments[] = new SegmentGarde($parent, $segment['jours'], $heure);
            }
        } elseif ('personnalise' === $rythme) {
            $durees = array_filter(array_map('trim', explode(',', (string) ($entree['durees'] ?? ''))), static fn (string $x): bool => '' !== $x);
            if ([] === $durees || \count($durees) > 20) {
                $erreurs['durees'] = 'coparentalite.erreurs.durees';
            }
            foreach ($durees as $index => $duree) {
                if (!ctype_digit($duree) || (int) $duree < 1 || (int) $duree > 60) {
                    $erreurs['durees'] = 'coparentalite.erreurs.durees';
                    break;
                }
                $parent = 0 === $index % 2 ? $debutParent : ('a' === $debutParent ? 'b' : 'a');
                $segments[] = new SegmentGarde($parent, (int) $duree, $heure);
            }
        } else {
            $erreurs['rythme'] = 'coparentalite.erreurs.rythme';
        }
        if (null !== $date && [] !== $segments) {
            try {
                new MotifGarde($date, $segments);
            } catch (\InvalidArgumentException) {
                $erreurs['general'] = 'coparentalite.erreurs.motif';
            }
        }
        if ([] !== $erreurs) {
            return ['valeurs' => null, 'erreurs' => $erreurs, 'parents' => $parents];
        }

        return ['valeurs' => ['parent_a_compte_id' => $aId, 'parent_a_libelle' => $aLibelle, 'parent_b_compte_id' => $bId,
            'parent_b_libelle' => $bLibelle, 'date_debut' => $date->format('Y-m-d'), 'zone_scolaire' => $zone,
            'departement' => '' === $departement ? null : $departement, 'lieu_passage' => '' === $lieu ? null : $lieu,
            'motif' => (new MotifGarde($date, $segments))->versTableau(), 'vacances' => ['mode' => $modeVacances, 'parent_debut' => $parentVacances, 'dates' => $datesVacances],
            'partage_compte_enfant' => '1' === ($entree['partage_compte_enfant'] ?? '0')], 'erreurs' => [], 'parents' => $parents];
    }

    /** @param array<string, mixed> $valeurs */
    /** @param array<string, mixed> $valeurs */
    public function enregistrer(Enfant $enfant, array $valeurs, int $versionAttendue, Utilisateur $auteur): bool
    {
        return $this->connexion->transaction(function () use ($enfant, $valeurs, $versionAttendue, $auteur): bool {
            $enregistre = $this->plannings->enregistrer($enfant->id, $valeurs, $versionAttendue, $auteur->id, $auteur->estDemo);
            if (!$enregistre) {
                return false;
            }
            $this->journal->ecrire($auteur, 'coparentalite.planning', 0 === $versionAttendue ? 'creer' : 'modifier', [
                'entite_id' => $enfant->id, 'entite_code' => 'E-'.$enfant->id, 'contexte' => ['version' => $versionAttendue + 1],
            ]);

            return true;
        });
    }

    private static function entier(mixed $valeur): ?int
    {
        return \is_string($valeur) && ctype_digit($valeur) ? (int) $valeur : (\is_int($valeur) ? $valeur : null);
    }

    private static function texte(mixed $valeur, int $maximum): string
    {
        return \is_string($valeur) ? mb_substr(trim($valeur), 0, $maximum) : '';
    }

    private static function date(string $valeur): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur, new \DateTimeZone('Europe/Paris'));
        $erreur = \DateTimeImmutable::getLastErrors();

        return false !== $date && (false === $erreur || (0 === $erreur['warning_count'] && 0 === $erreur['error_count'])) && $date->format('Y-m-d') === $valeur ? $date : null;
    }
}
