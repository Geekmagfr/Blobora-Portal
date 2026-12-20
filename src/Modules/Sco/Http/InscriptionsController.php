<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Http;

use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Sco\Domain\Semaine;
use Blobora\Modules\Sco\Infrastructure\AnneeDepot;
use Blobora\Modules\Sco\Infrastructure\CreneauDepot;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Permissions;
use Blobora\Modules\Sco\Service\ConflitDeVersion;
use Blobora\Modules\Sco\Service\EnfantsSco;
use Blobora\Modules\Sco\Service\GestionCreneaux;
use Blobora\Modules\Sco\Service\GestionInscriptions;

/** Années et inscriptions des enfants visibles, emploi du temps de chaque inscription (SPECIFICATION §4.1, §4.2). */
final class InscriptionsController extends ControleurSco
{
    public function __construct(
        Vues $vues,
        EnfantsSco $enfants,
        InscriptionDepot $inscriptions,
        private readonly AnneeDepot $annees,
        private readonly CreneauDepot $creneaux,
        private readonly GestionInscriptions $gestion,
        private readonly GestionCreneaux $gestionCreneaux,
        private readonly ListeDepot $listes,
        private readonly TiersDepot $tiers,
        private readonly Policy $policy,
    ) {
        parent::__construct($vues, $enfants, $inscriptions);
    }

    public function liste(Request $requete): Response
    {
        if (null !== ($invitation = $this->invitation($requete))) {
            return $invitation;
        }
        $compte = $this->utilisateur($requete);
        $enfants = $this->enfants->visibles($compte);
        $parEnfant = [];
        foreach ($this->inscriptions->desEnfants(array_keys($enfants)) as $i) {
            $parEnfant[(int) $i['enfant_id']][] = $i;
        }

        return $this->vues->reponse('@sco/inscriptions/liste.html.twig', ['enfants' => $enfants, 'inscriptions' => $parEnfant,
            'annee' => $this->annees->duJour((new \DateTimeImmutable('today'))->format('Y-m-d')),
            'peut_creer' => $this->policy->autorise($compte, Permissions::CREER),
            'peut_gerer' => array_map(fn (Enfant $e): bool => $this->enfants->peutGerer($compte, $e), $enfants)], $requete);
    }

    public function nouvelle(Request $requete): Response
    {
        if (null !== ($invitation = $this->invitation($requete))) {
            return $invitation;
        }
        $enfantId = (int) $requete->query('enfant', 0);
        $enfant = $enfantId > 0 ? $this->enfant($requete, $enfantId) : null;
        $valeurs = null === $enfant ? [] : $this->gestion->propositions($enfant);

        return $this->formulaire($requete, null, $valeurs, [], 200);
    }

    public function creer(Request $requete): Response
    {
        $enfant = $this->enfant($requete, (int) $requete->post('enfant_id', 0));
        [$erreurs, $code] = $this->gestion->creer($enfant, $requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs || null === $code) {
            return $this->formulaire($requete, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/inscriptions/'.$code, 'sco.inscriptions.messages.creee');
    }

    public function fiche(Request $requete, string $code): Response
    {
        return $this->afficher($requete, $code, [], [], 200);
    }

    public function edition(Request $requete, string $code): Response
    {
        [$i] = $this->inscription($requete, $code);

        return $this->formulaire($requete, $i, self::valeurs($i), [], 200);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        [$i] = $this->inscription($requete, $code);
        try {
            $erreurs = $this->gestion->modifier($i, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $i, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $i, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/inscriptions/'.$code, 'sco.inscriptions.messages.enregistree');
    }

    public function corbeille(Request $requete, string $code): Response
    {
        [$i] = $this->inscription($requete, $code);
        $this->gestion->corbeille($i, $this->utilisateur($requete));

        return $this->rediriger($requete, '/vie-scolaire/inscriptions', 'sco.inscriptions.messages.corbeille');
    }

    public function creerCreneau(Request $requete, string $code): Response
    {
        [$i] = $this->inscription($requete, $code);
        $erreurs = $this->gestionCreneaux->creer($i, $requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->afficher($requete, $code, $erreurs, self::saisie($requete), 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/inscriptions/'.$code.'#emploi-du-temps', 'sco.creneaux.messages.ajoute');
    }

    public function editionCreneau(Request $requete, string $code, string $id): Response
    {
        [$i, $c] = $this->creneau($requete, $code, $id);

        return $this->formulaireCreneau($requete, $i, $c, self::valeurs($c), [], 200);
    }

    public function enregistrerCreneau(Request $requete, string $code, string $id): Response
    {
        [$i, $c] = $this->creneau($requete, $code, $id);
        try {
            $erreurs = $this->gestionCreneaux->modifier($i, $c, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaireCreneau($requete, $i, $c, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaireCreneau($requete, $i, $c, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/inscriptions/'.$code.'#emploi-du-temps', 'sco.creneaux.messages.enregistre');
    }

    public function supprimerCreneau(Request $requete, string $code, string $id): Response
    {
        [$i, $c] = $this->creneau($requete, $code, $id);
        $this->gestionCreneaux->supprimer($i, $c, $this->utilisateur($requete));

        return $this->rediriger($requete, '/vie-scolaire/inscriptions/'.$code.'#emploi-du-temps', 'sco.creneaux.messages.supprime');
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, mixed>  $valeurs créneau à réafficher
     */
    private function afficher(Request $requete, string $code, array $erreurs, array $valeurs, int $statut): Response
    {
        [$i, $enfant] = $this->inscription($requete, $code);
        $compte = $this->utilisateur($requete);
        $etablissement = null === $i['etablissement_id'] ? null : $this->tiers->parId((int) $i['etablissement_id']);
        $enseignant = null === $i['enseignant_id'] ? null : $this->tiers->parId((int) $i['enseignant_id']);
        $grille = [];
        foreach ($this->creneaux->desInscriptions([(int) $i['id']])[(int) $i['id']] ?? [] as $c) {
            $grille[(int) $c['jour']][] = $c;
        }
        ksort($grille);

        return $this->vues->reponse('@sco/inscriptions/fiche.html.twig', ['i' => $i, 'enfant' => $enfant, 'etablissement' => $etablissement, 'enseignant' => $enseignant,
            'grille' => $grille, 'erreurs' => $erreurs, 'valeurs' => $valeurs + ['semaine' => Semaine::Toutes->value], 'options' => $this->optionsCreneau($i),
            'peut_creer' => $this->policy->autorise($compte, Permissions::CREER), 'peut_modifier' => $this->policy->autorise($compte, Permissions::MODIFIER),
            'peut_corbeille' => $this->policy->autorise($compte, Permissions::CORBEILLE)], $requete, $statut);
    }

    /**
     * @param array<string, mixed>|null $i
     * @param array<string, mixed>      $valeurs
     * @param array<string, string>     $erreurs
     */
    private function formulaire(Request $requete, ?array $i, array $valeurs, array $erreurs, int $statut): Response
    {
        $compte = $this->utilisateur($requete);
        $enfants = array_map(static fn (Enfant $e): array => ['valeur' => (string) $e->id, 'libelle' => $e->prenom], array_values($this->enfants->visibles($compte)));
        $annees = array_map(static fn (array $a): array => ['valeur' => (string) $a['id'], 'libelle' => (string) $a['libelle']], $this->annees->toutes());
        $niveaux = array_map(static fn ($v): array => ['valeur' => (string) $v->id, 'libelle' => $v->libelle], $this->listes->valeursActives(GestionInscriptions::NIVEAUX));
        $tiers = [['valeur' => '', 'libelle' => 'sco.inscriptions.aucun']];
        foreach (['etablissement_id', 'enseignant_id'] as $champ) {
            $options[$champ] = array_merge($tiers, $this->tiers->choix(isset($valeurs[$champ]) && '' !== $valeurs[$champ] ? (int) $valeurs[$champ] : null));
        }

        return $this->vues->reponse('@sco/inscriptions/formulaire.html.twig', ['i' => $i, 'valeurs' => $valeurs, 'erreurs' => $erreurs,
            'enfants' => $enfants, 'annees' => $annees, 'niveaux' => $niveaux, 'options' => $options], $requete, $statut);
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $c
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaireCreneau(Request $requete, array $i, array $c, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@sco/inscriptions/creneau.html.twig', ['i' => $i, 'c' => $c, 'valeurs' => $valeurs, 'erreurs' => $erreurs,
            'options' => $this->optionsCreneau($i)], $requete, $statut);
    }

    /**
     * @param array<string, mixed> $i
     *
     * @return array<string, list<array{valeur: string, libelle: string}>>
     */
    private function optionsCreneau(array $i): array
    {
        $jours = [];
        foreach (range(1, 6) as $j) {
            $jours[] = ['valeur' => (string) $j, 'libelle' => 'sco.jours.'.$j];
        }
        $semaines = array_map(static fn (Semaine $s): array => ['valeur' => $s->value, 'libelle' => 'sco.semaines.'.$s->value], Semaine::cases());

        return ['jours' => $jours, 'semaines' => 1 === (int) $i['alternance'] ? $semaines : [],
            'matieres' => array_map(static fn ($v): array => ['valeur' => (string) $v->id, 'libelle' => $v->libelle], $this->listes->valeursActives(GestionInscriptions::MATIERES)),
            'enseignants' => array_merge([['valeur' => '', 'libelle' => 'sco.inscriptions.aucun']], $this->tiers->choix())];
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function creneau(Request $requete, string $code, string $id): array
    {
        [$i] = $this->inscription($requete, $code);
        $c = $this->creneaux->parId((int) $id, (int) $i['id']);

        return null === $c ? throw HttpException::introuvable() : [$i, $c];
    }
}
