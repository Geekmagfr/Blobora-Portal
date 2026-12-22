<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Http;

use Blobora\Core\Domain\Document\Document;
use Blobora\Core\Domain\Document\DocumentBlock;
use Blobora\Core\Domain\Document\DocumentSection;
use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\ServiceDocuments;
use Blobora\Modules\Coparentalite\Domain\CalculateurCalendrier;
use Blobora\Modules\Coparentalite\Domain\CalendrierScolaireOfficiel;
use Blobora\Modules\Coparentalite\Domain\JoursFeriesFrance;
use Blobora\Modules\Coparentalite\Domain\MotifGarde;
use Blobora\Modules\Coparentalite\Domain\PartageVacances;
use Blobora\Modules\Coparentalite\Domain\RythmesStandards;
use Blobora\Modules\Coparentalite\Infrastructure\PlanningDepot;
use Blobora\Modules\Coparentalite\Infrastructure\PropositionDepot;
use Blobora\Modules\Coparentalite\Permissions;
use Blobora\Modules\Coparentalite\Service\ExportateurIcs;
use Blobora\Modules\Coparentalite\Service\GestionPlanning;

final class PlanningController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly Policy $policy,
        private readonly EnfantsInterface $enfants,
        private readonly PlanningDepot $plannings,
        private readonly GestionPlanning $gestion,
        private readonly CalculateurCalendrier $calculateur,
        private readonly JoursFeriesFrance $feries,
        private readonly CalendrierScolaireOfficiel $calendriers,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly PartageVacances $partageVacances,
        private readonly PropositionDepot $propositions,
        private readonly ExportateurIcs $exportateurIcs,
        private readonly ServiceDocuments $documents,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $compte = $this->utilisateur($requete);
        $lignes = [];
        foreach ($this->enfants->visibles($compte) as $enfant) {
            $planning = $this->plannings->pourEnfant($enfant->id);
            if (!$this->peutConsulter($compte, $enfant, $planning)) {
                continue;
            }
            $lignes[] = ['enfant' => $enfant, 'planning' => $planning,
                'peut_modifier' => $this->peutModifier($compte, $enfant)];
        }

        return $this->vues->reponse('@coparentalite/liste.html.twig', ['enfants' => $lignes, 'referentiel_disponible' => $this->enfants->disponible()], $requete);
    }

    public function enfant(Request $requete, string $id): Response
    {
        $compte = $this->utilisateur($requete);
        $enfant = $this->visible($compte, (int) $id);
        $planning = $this->plannings->pourEnfant($enfant->id);
        if (!$this->peutConsulter($compte, $enfant, $planning)) {
            throw HttpException::introuvable();
        }
        $annee = self::annee($requete->query('annee'));
        $formulaire = $this->valeursFormulaire($planning, $enfant, $compte);
        $donnees = ['enfant' => $enfant, 'planning' => $planning, 'annee' => $annee, 'modifiable' => $this->peutModifier($compte, $enfant),
            'formulaire' => $formulaire, 'erreurs' => [], 'parents' => $this->parents($enfant), 'rythmes' => RythmesStandards::tous(), 'rapport' => null, 'vacances' => []];
        $donnees['propositions'] = null !== $planning && $enfant->estRattache($compte->id) ? $this->propositions->pourEnfant($enfant->id) : [];
        $donnees['compte_courant_id'] = $compte->id;
        $donnees['parent_participant'] = $enfant->estRattache($compte->id);
        if (null !== $planning && $planning['actif']) {
            $motif = MotifGarde::depuisTableau($planning['motif']);
            $du = new \DateTimeImmutable(sprintf('%04d-01-01', $annee), new \DateTimeZone($motif->zone));
            $au = new \DateTimeImmutable(sprintf('%04d-12-31', $annee), new \DateTimeZone($motif->zone));
            $jours = $this->calculateur->calculer($motif, $du, $au);
            $vacances = $this->periodesScolaires((string) $planning['zone_scolaire'], $annee);
            $jours = $this->partageVacances->appliquer($jours, $vacances, $planning['vacances'] ?? ['mode' => 'aucun', 'parent_debut' => 'a']);
            $jours = $this->calculateur->appliquerExceptions($jours, $this->propositions->exceptions($enfant->id, $du, $au));
            $parDate = [];
            foreach ($jours as $jour) {
                if ($jour->connu) {
                    $parDate[$jour->date->format('Y-m-d')] = $jour;
                }
            }
            $rapport = ['jours_a' => 0.0, 'jours_b' => 0.0, 'nuits_a' => 0, 'nuits_b' => 0, 'dates_inconnues' => 0];
            foreach ($jours as $jour) {
                if (!$jour->connu) {
                    ++$rapport['dates_inconnues'];
                    continue;
                }
                $rapport['jours_a'] += $jour->joursA;
                $rapport['jours_b'] += $jour->joursB;
                ++$rapport['nuits_'.$jour->parentNuit];
            }
            $rapport['feries'] = $this->rapportFeries($annee, (string) ($planning['departement'] ?? ''), $parDate);
            $donnees['rapport'] = $rapport;
            $debutAnnee = $du->format('Y-m-d');
            $finAnnee = $du->modify('+1 year')->format('Y-m-d');
            $donnees['vacances'] = array_values(array_filter($vacances, static fn ($periode): bool => $periode->debut->format('Y-m-d') < $finAnnee && $periode->reprise->format('Y-m-d') > $debutAnnee));
        }

        return $this->vues->reponse('@coparentalite/enfant.html.twig', $donnees, $requete);
    }

    public function enregistrer(Request $requete, string $id): Response
    {
        $compte = $this->utilisateur($requete);
        $enfant = $this->visible($compte, (int) $id);
        if (!$this->peutModifier($compte, $enfant)) {
            throw HttpException::interdit();
        }
        $courant = $this->plannings->pourEnfant($enfant->id);
        $version = $requete->post('version');
        $version = \is_string($version) && ctype_digit($version) ? (int) $version : 0;
        $resultat = $this->gestion->valider($requete->toutPost(), $enfant, $compte, $this->gere($compte), $version);
        if ([] !== $resultat['erreurs'] || null === $resultat['valeurs']) {
            return $this->vues->reponse('@coparentalite/enfant.html.twig', [
                'enfant' => $enfant, 'planning' => $courant, 'annee' => (int) date('Y'), 'modifiable' => true,
                'formulaire' => $requete->toutPost(), 'erreurs' => $resultat['erreurs'], 'parents' => $resultat['parents'],
                'rythmes' => RythmesStandards::tous(), 'rapport' => null, 'vacances' => [],
                'propositions' => $this->propositions->pourEnfant($enfant->id), 'compte_courant_id' => $compte->id,
                'parent_participant' => $enfant->estRattache($compte->id),
            ], $requete, 422);
        }
        if (!$this->gestion->enregistrer($enfant, $resultat['valeurs'], $version, $compte)) {
            return $this->rediriger($requete, '/coparentalite/enfants/'.$enfant->id, 'coparentalite.erreurs.conflit', 'erreur');
        }

        return $this->rediriger($requete, '/coparentalite/enfants/'.$enfant->id, 'coparentalite.messages.enregistre');
    }

    public function exporterIcs(Request $requete, string $id): Response
    {
        $compte = $this->utilisateur($requete);
        $enfant = $this->visible($compte, (int) $id);
        $planning = $this->plannings->pourEnfant($enfant->id);
        if (!$this->peutConsulter($compte, $enfant, $planning)) {
            throw HttpException::introuvable();
        }
        if (null === $planning || empty($planning['actif'])) {
            throw HttpException::introuvable();
        }
        $annee = self::annee($requete->query('annee'));
        $nom = '1' === $requete->query('inclure_nom_enfant') ? $enfant->prenom : null;
        $motif = MotifGarde::depuisTableau($planning['motif']);
        $du = new \DateTimeImmutable(sprintf('%04d-01-01', $annee), new \DateTimeZone($motif->zone));
        $au = new \DateTimeImmutable(sprintf('%04d-12-31', $annee), new \DateTimeZone($motif->zone));
        $exceptions = $this->propositions->exceptions($enfant->id, $du, $au);
        $contenu = $this->exportateurIcs->exporter($enfant->id, $planning, $annee, $exceptions, null !== $nom, $nom);

        return new Response($contenu, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8; method=PUBLISH',
            'Content-Disposition' => 'attachment; filename="planning-garde-'.$annee.'.ics"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exporterPdf(Request $requete, string $id): Response
    {
        $annee = self::annee($requete->query('annee'));
        $contenu = $this->documents->pdf($this->documentAnnuel($requete, $id));

        return new Response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="planning-garde-'.$annee.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exporterPmd(Request $requete, string $id): Response
    {
        $annee = self::annee($requete->query('annee'));
        $contenu = $this->documents->portableMarkdown($this->documentAnnuel($requete, $id));

        return new Response($contenu, 200, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="planning-garde-'.$annee.'.pmd"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function documentAnnuel(Request $requete, string $id): Document
    {
        $compte = $this->utilisateur($requete);
        $enfant = $this->visible($compte, (int) $id);
        $planning = $this->plannings->pourEnfant($enfant->id);
        if (!$this->peutConsulter($compte, $enfant, $planning) || null === $planning || !$planning['actif']) {
            throw HttpException::introuvable();
        }

        $annee = self::annee($requete->query('annee'));
        $motif = MotifGarde::depuisTableau($planning['motif']);
        $debut = new \DateTimeImmutable(sprintf('%04d-01-01', $annee), new \DateTimeZone($motif->zone));
        $fin = new \DateTimeImmutable(sprintf('%04d-12-31', $annee), new \DateTimeZone($motif->zone));
        $jours = $this->calculateur->calculer($motif, $debut, $fin);
        $vacances = $this->periodesScolaires((string) $planning['zone_scolaire'], $annee);
        $vacancesAnnee = array_values(array_filter($vacances, static fn ($periode): bool => $periode->debut < $fin->modify('+1 day') && $periode->reprise > $debut));
        $jours = $this->partageVacances->appliquer($jours, $vacances, $planning['vacances'] ?? ['mode' => 'aucun', 'parent_debut' => 'a']);
        $jours = $this->calculateur->appliquerExceptions($jours, $this->propositions->exceptions($enfant->id, $debut, $fin));
        $rapport = ['jours_a' => 0.0, 'jours_b' => 0.0, 'nuits_a' => 0, 'nuits_b' => 0, 'dates_inconnues' => 0];
        $parDate = [];
        foreach ($jours as $jour) {
            if (!$jour->connu) {
                ++$rapport['dates_inconnues'];
                continue;
            }
            $rapport['jours_a'] += $jour->joursA;
            $rapport['jours_b'] += $jour->joursB;
            ++$rapport['nuits_'.$jour->parentNuit];
            $parDate[$jour->date->format('Y-m-d')] = $jour;
        }
        $rapport['feries'] = $this->rapportFeries($annee, (string) ($planning['departement'] ?? ''), $parDate);
        $nomEnfant = '1' === $requete->query('inclure_nom_enfant') ? ' — '.$enfant->prenom : '';
        $resume = DocumentBlock::tableau(
            ['Parent', 'Jours équivalents', 'Nuits', 'Fériés équivalents', 'Fériés le week-end'],
            [
                [(string) $planning['parent_a_libelle'], self::nombre($rapport['jours_a']), (string) $rapport['nuits_a'], self::nombre($rapport['feries']['a']), self::nombre($rapport['feries']['weekend_a'])],
                [(string) $planning['parent_b_libelle'], self::nombre($rapport['jours_b']), (string) $rapport['nuits_b'], self::nombre($rapport['feries']['b']), self::nombre($rapport['feries']['weekend_b'])],
            ],
        );
        $detailsFeries = [];
        foreach ($rapport['feries']['dates'] as $ferie) {
            $detailsFeries[] = $ferie['date'].' — '.$ferie['libelle'].($ferie['weekend'] ? ' (samedi ou dimanche)' : '')
                .': '.(string) $planning['parent_a_libelle'].' '.self::nombre($ferie['a']).', '.(string) $planning['parent_b_libelle'].' '.self::nombre($ferie['b']);
        }
        $detailsVacances = [];
        foreach ($vacancesAnnee as $periode) {
            $detailsVacances[] = $periode->nom.' : du '.$periode->debut->format('d/m/Y').' au '.$periode->reprise->modify('-1 day')->format('d/m/Y').' (zone '.$periode->zone.')';
        }
        $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        $calendrier = [];
        for ($numeroMois = 1; $numeroMois <= 12; ++$numeroMois) {
            $lignes = [];
            $date = $debut->setDate($annee, $numeroMois, 1);
            $nombreJours = (int) $date->format('t');
            for ($numeroJour = 1; $numeroJour <= $nombreJours; ++$numeroJour) {
                $date = $date->setDate($annee, $numeroMois, $numeroJour);
                $cle = $date->format('Y-m-d');
                $jour = $parDate[$cle] ?? null;
                $parent = null === $jour || null === $jour->parentNuit ? 'Non déterminé' : (string) $planning['parent_'.$jour->parentNuit.'_libelle'];
                $reperes = [];
                foreach ($rapport['feries']['dates'] as $ferie) {
                    if ($ferie['date'] === $cle) {
                        $reperes[] = $ferie['libelle'].($ferie['weekend'] ? ' (week-end)' : '');
                    }
                }
                foreach ($vacancesAnnee as $periode) {
                    if ($periode->contient($date)) {
                        $reperes[] = 'Vacances : '.$periode->nom;
                    }
                }
                $lignes[] = [
                    $date->format('d/m/Y'),
                    $parent,
                    null === $jour ? '—' : self::nombre($jour->joursA),
                    null === $jour ? '—' : self::nombre($jour->joursB),
                    '' === implode(' · ', $reperes) ? '—' : implode(' · ', $reperes),
                ];
            }
            $calendrier[] = DocumentBlock::titre(ucfirst($mois[$numeroMois - 1]));
            $calendrier[] = DocumentBlock::tableau(['Date', 'Nuit chez', 'Jour '.(string) $planning['parent_a_libelle'], 'Jour '.(string) $planning['parent_b_libelle'], 'Jour férié ou période'], $lignes);
        }
        $sourcesScolaires = array_values(array_unique(array_map(static fn ($periode): string => $periode->anneeScolaire.' — '.$periode->source, $vacancesAnnee)));
        $references = [DocumentBlock::paragraphe('Jours fériés légaux français calculés pour l’année civile; jours locaux inclus selon le département du planning.')];
        $references[] = [] === $sourcesScolaires
            ? DocumentBlock::paragraphe('Aucune source de calendrier scolaire publiée pour cette zone et ces années.')
            : DocumentBlock::liste(array_map(static fn (string $source): string => 'Calendrier scolaire officiel, zone '.(string) $planning['zone_scolaire'].' : '.$source, $sourcesScolaires));
        $document = new Document('Planning de garde'.$nomEnfant.' — '.$annee, 'fr-FR', [
            new DocumentSection('Répartition annuelle', [$resume]),
            new DocumentSection('Jours fériés', [] === $detailsFeries ? [DocumentBlock::paragraphe('Aucun jour férié applicable.')] : [DocumentBlock::liste($detailsFeries)]),
            new DocumentSection('Vacances scolaires', [] === $detailsVacances ? [DocumentBlock::paragraphe('Aucune période officielle n’est publiée pour cette zone et ces années.')] : [DocumentBlock::liste($detailsVacances)]),
            new DocumentSection('Calendrier jour par jour', $calendrier),
            new DocumentSection('Références', $references),
        ]);

        return $document;
    }

    private function visible(Utilisateur $compte, int $id): \Blobora\Core\Domain\Enfant\Enfant
    {
        return $this->enfants->enfant($compte, $id) ?? throw HttpException::introuvable();
    }

    private function peutModifier(Utilisateur $compte, \Blobora\Core\Domain\Enfant\Enfant $enfant): bool
    {
        return $this->policy->autorise($compte, Permissions::GERER)
            || ($this->policy->autorise($compte, Permissions::CREER) && $enfant->estRattache($compte->id));
    }

    /** @param array<string, mixed>|null $planning */
    private function peutConsulter(Utilisateur $compte, \Blobora\Core\Domain\Enfant\Enfant $enfant, ?array $planning): bool
    {
        return $this->policy->autorise($compte, Permissions::GERER)
            || $enfant->estRattache($compte->id)
            || (null !== $planning && $enfant->compteEnfant === $compte->id && !empty($planning['partage_compte_enfant']));
    }

    private function gere(Utilisateur $compte): bool
    {
        return $this->policy->autorise($compte, Permissions::GERER);
    }

    /** @return list<array{id: int, nom: string}> */
    private function parents(\Blobora\Core\Domain\Enfant\Enfant $enfant): array
    {
        $parents = [];
        foreach ($enfant->comptesRattaches as $id) {
            $parent = $this->utilisateurs->parId($id);
            if (null !== $parent && $parent->actif && !$parent->estAnonymise()) {
                $parents[] = ['id' => $id, 'nom' => $parent->nomAffiche];
            }
        }

        return $parents;
    }

    /**
     * @param array<string, mixed>|null $planning
     *
     * @return array<string, mixed>
     */
    private function valeursFormulaire(?array $planning, \Blobora\Core\Domain\Enfant\Enfant $enfant, Utilisateur $compte): array
    {
        if (null !== $planning) {
            $premier = $planning['motif']['segments'][0] ?? ['parent' => 'a'];

            return ['version' => (string) $planning['version'], 'parent_a_compte_id' => (string) ($planning['parent_a_compte_id'] ?? ''),
                'parent_b_compte_id' => (string) ($planning['parent_b_compte_id'] ?? ''), 'parent_a_libelle' => (string) $planning['parent_a_libelle'],
                'parent_b_libelle' => (string) $planning['parent_b_libelle'], 'date_debut' => (string) $planning['date_debut'],
                'heure_passage' => (string) ($planning['motif']['segments'][0]['heure_passage'] ?? '16:45'), 'lieu_passage' => (string) ($planning['lieu_passage'] ?? ''),
                'zone_scolaire' => (string) $planning['zone_scolaire'], 'departement' => (string) ($planning['departement'] ?? ''),
                'vacances_mode' => (string) ($planning['vacances']['mode'] ?? 'aucun'), 'vacances_parent_debut' => (string) ($planning['vacances']['parent_debut'] ?? 'a'),
                'partage_compte_enfant' => !empty($planning['partage_compte_enfant']) ? '1' : '0',
                'vacances_dates' => implode('; ', array_map(static fn (array $d): string => $d['debut'].'/'.$d['fin'].':'.$d['parent'], $planning['vacances']['dates'] ?? [])),
                'rythme' => $this->nomRythme($planning['motif']['segments'] ?? []), 'durees' => implode(', ', array_map(static fn (array $s): int => (int) $s['jours'], $planning['motif']['segments'] ?? [])), 'parent_debut' => (string) ($premier['parent'] ?? 'a')];
        }
        $a = $enfant->estRattache($compte->id) ? $compte->id : ($enfant->comptesRattaches[0] ?? 0);
        $b = null;
        foreach ($enfant->comptesRattaches as $id) {
            if ($id !== $a) {
                $b = $id;
                break;
            }
        }
        $parentA = $this->utilisateurs->parId($a);
        $parentB = null === $b ? null : $this->utilisateurs->parId($b);

        return ['version' => '0', 'parent_a_compte_id' => (string) $a, 'parent_b_compte_id' => null === $b ? '' : (string) $b,
            'parent_a_libelle' => $parentA->nomAffiche ?? $compte->nomAffiche, 'parent_b_libelle' => $parentB->nomAffiche ?? 'Autre parent',
            'date_debut' => date('Y-m-d'), 'heure_passage' => '16:45', 'lieu_passage' => 'Sortie de l’école', 'zone_scolaire' => 'A',
            'departement' => '', 'rythme' => 'semaine_semaine', 'parent_debut' => 'a', 'vacances_mode' => 'aucun', 'vacances_parent_debut' => 'a', 'vacances_dates' => '', 'partage_compte_enfant' => '0'];
    }

    /** @param list<array{jours: int}> $segments */
    private function nomRythme(array $segments): string
    {
        $durees = array_map(static fn (array $s): int => (int) $s['jours'], $segments);
        foreach (RythmesStandards::tous() as $cle => $standard) {
            if ($durees === array_map(static fn (array $s): int => $s['jours'], $standard)) {
                return $cle;
            }
        }

        return 'personnalise';
    }

    /** @return list<\Blobora\Modules\Coparentalite\Domain\PeriodeScolaire> */
    private function periodesScolaires(string $zone, int $annee): array
    {
        $periodes = [];
        foreach ([$annee - 1, $annee, $annee + 1] as $anneeScolaire) {
            try {
                array_push($periodes, ...$this->calendriers->periodes($zone, $anneeScolaire));
            } catch (\OutOfBoundsException) {
            }
        }

        return $periodes;
    }

    /**
     * @param array<string, \Blobora\Modules\Coparentalite\Domain\JourCalcule> $jours
     *
     * @return array{a: float, b: float, weekend_a: float, weekend_b: float, dates: list<array{date: string, libelle: string, weekend: bool, a: float, b: float}>}
     */
    private function rapportFeries(int $annee, string $departement, array $jours): array
    {
        $resultat = ['a' => 0.0, 'b' => 0.0, 'weekend_a' => 0.0, 'weekend_b' => 0.0, 'dates' => []];
        foreach ($this->feries->pourAnnee($annee, '' === $departement ? null : $departement) as $ferie) {
            $cle = $ferie->date->format('Y-m-d');
            if (!isset($jours[$cle])) {
                continue;
            }
            $jour = $jours[$cle];
            $resultat['a'] += $jour->joursA;
            $resultat['b'] += $jour->joursB;
            if ($ferie->weekend()) {
                $resultat['weekend_a'] += $jour->joursA;
                $resultat['weekend_b'] += $jour->joursB;
            }
            $resultat['dates'][] = ['date' => $cle, 'libelle' => $ferie->libelle, 'weekend' => $ferie->weekend(), 'a' => $jour->joursA, 'b' => $jour->joursB];
        }

        return $resultat;
    }

    private static function annee(mixed $valeur): int
    {
        $annee = \is_string($valeur) && ctype_digit($valeur) ? (int) $valeur : (int) date('Y');

        return $annee >= 1900 && $annee <= 2200 ? $annee : (int) date('Y');
    }

    private static function nombre(float $nombre): string
    {
        return number_format($nombre, 2, ',', ' ');
    }
}
