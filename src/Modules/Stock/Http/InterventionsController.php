<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Intervention\Intervention;
use PortailAsso\Modules\Stock\Domain\Intervention\ReglesIntervention;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Infrastructure\InterventionDepot;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\PretDepot;
use PortailAsso\Modules\Stock\Service\GestionInterventions;

/**
 * Interventions (SPECIFICATION.md §10) : vue Atelier (tablette), « Signaler un
 * problème » depuis la fiche objet ou un retour de prêt dégradé, fiche avec les
 * actions Je m'en occupe, Clôturer, Annuler, et correction.
 */
final class InterventionsController extends ControleurAbstrait
{
    private const CHAMPS = ['type', 'priorite', 'description', 'bloquante', 'date_prevue', 'version'];

    public function __construct(
        private readonly Vues $vues,
        private readonly GestionInterventions $gestion,
        private readonly InterventionDepot $interventions,
        private readonly ObjetDepot $objets,
        private readonly LieuDepot $lieux,
        private readonly PretDepot $prets,
        private readonly ListeDepot $listes,
        private readonly TiersDepot $tiers,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly JournalLecteur $journal,
        private readonly ArticleDepot $articles,
    ) {
    }

    public function atelier(Request $requete): Response
    {
        $statut = \is_string($requete->query('statut')) && \in_array($requete->query('statut'), InterventionDepot::STATUTS, true) ? $requete->query('statut') : 'ouvertes';
        $lieu = (int) (\is_string($requete->query('lieu')) ? $requete->query('lieu') : 0);
        $type = (int) (\is_string($requete->query('type')) ? $requete->query('type') : 0);
        $lieux = [];
        foreach ($this->lieux->tous() as $l) {
            $lieux[] = ['id' => $l->id, 'nom' => $l->nom];
        }

        return $this->vues->reponse('@stock/interventions/atelier.html.twig', [
            'lignes' => $this->interventions->atelier(['statut' => $statut, 'lieu' => $lieu, 'type' => $type]),
            'statut' => $statut,
            'statuts' => InterventionDepot::STATUTS,
            'lieu' => $lieu,
            'type' => $type,
            'lieux' => $lieux,
            'types' => $this->gestion->valeursProposees('stock.type_intervention'),
            'par_priorite' => $this->interventions->ouvertesParPriorite(),
            'aujourdhui' => new \DateTimeImmutable('today'),
        ], $requete);
    }

    public function nouvelle(Request $requete, string $code): Response
    {
        $objet = $this->objet($code);
        $ligne = $this->ligneDegradee($objet, $requete->query('ligne'));
        $valeurs = [
            'bloquante' => '1',
            'type' => (string) $this->listes->valeurParCode('stock.type_intervention', 'reparation')?->id,
            'priorite' => (string) $this->listes->valeurParCode('stock.priorite', null === $ligne ? 'a_prevoir' : 'important')?->id,
            'description' => (string) ($ligne['commentaire_retour'] ?? ''),
        ];

        return $this->formulaire($requete, $objet, null, $valeurs, [], $ligne['id'] ?? null);
    }

    public function creer(Request $requete, string $code): Response
    {
        $objet = $this->objet($code);
        $ligne = $this->ligneDegradee($objet, $requete->post('ligne'));
        try {
            [$id, $erreurs] = $this->gestion->signaler($objet, $requete->toutPost(), $this->utilisateur($requete), $ligne['id'] ?? null);
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $objet, null, $this->saisie($requete), ['general' => $e->cleMessage], $ligne['id'] ?? null, 409);
        }
        if (null === $id) {
            return $this->formulaire($requete, $objet, null, $this->saisie($requete), $erreurs, $ligne['id'] ?? null, 422);
        }

        return $this->rediriger($requete, '/interventions/'.$id, 'stock.interventions.messages.signalee');
    }

    public function fiche(Request $requete, string $id): Response
    {
        return $this->afficher($requete, $this->trouver($id));
    }

    public function edition(Request $requete, string $id): Response
    {
        $intervention = $this->trouver($id);
        if (!$intervention->statut->estOuverte()) {
            return $this->rediriger($requete, '/interventions/'.$intervention->id, 'stock.interventions.erreurs.action', 'erreur');
        }

        return $this->formulaire($requete, $this->objetDe($intervention), $intervention, [
            'type' => (string) $intervention->typeId,
            'priorite' => (string) $intervention->prioriteId,
            'description' => $intervention->description,
            'bloquante' => $intervention->bloquante ? '1' : '',
            'date_prevue' => (string) $intervention->datePrevue?->format('Y-m-d'),
            'version' => (string) $intervention->version,
        ], []);
    }

    public function enregistrer(Request $requete, string $id): Response
    {
        $intervention = $this->trouver($id);
        try {
            $erreurs = $this->gestion->modifier($intervention, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $this->objetDe($intervention), $intervention, $this->saisie($requete), ['general' => $e->cleMessage], null, 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $this->objetDe($intervention), $intervention, $this->saisie($requete), $erreurs, null, 422);
        }

        return $this->rediriger($requete, '/interventions/'.$intervention->id, 'stock.interventions.messages.modifiee');
    }

    public function prendre(Request $requete, string $id): Response
    {
        $intervention = $this->trouver($id);
        try {
            $this->gestion->prendre($intervention, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $this->trouver($id), ['general' => $e->cleMessage], 409);
        }

        // Depuis la vue Atelier, on y reste pour enchaîner.
        return $this->rediriger($requete, 'atelier' === $requete->post('retour') ? '/atelier' : '/interventions/'.$intervention->id, 'stock.interventions.messages.prise');
    }

    public function cloturer(Request $requete, string $id): Response
    {
        $intervention = $this->trouver($id);
        try {
            $erreurs = $this->gestion->cloturer($intervention, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $this->trouver($id), ['general' => $e->cleMessage], 409);
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, $intervention, $erreurs, 422);
        }
        $objet = $this->objetDe($intervention);

        return $this->rediriger($requete, '/interventions/'.$intervention->id, 'a_recuperer' === $objet->etapeConfie?->value ? 'stock.interventions.messages.cloturee_a_recuperer' : 'stock.interventions.messages.cloturee');
    }

    public function annuler(Request $requete, string $id): Response
    {
        $intervention = $this->trouver($id);
        try {
            $this->gestion->annuler($intervention, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $this->trouver($id), ['general' => $e->cleMessage], 409);
        }

        return $this->rediriger($requete, '/interventions/'.$intervention->id, 'stock.interventions.messages.annulee');
    }

    /** @param array<string, string> $erreurs */
    private function afficher(Request $requete, Intervention $intervention, array $erreurs = [], int $statut = 200): Response
    {
        $objet = $this->objetDe($intervention);
        $nom = static fn (?int $id, UtilisateurDepot $u): ?string => null === $id ? null : $u->parId($id)?->nomAffiche;

        return $this->vues->reponse('@stock/interventions/fiche.html.twig', [
            'intervention' => $intervention,
            'objet' => $objet,
            'lieu' => $this->lieux->parId($objet->lieuId),
            'type' => $this->listes->valeur($intervention->typeId),
            'priorite' => $this->listes->valeur($intervention->prioriteId),
            'etat_objet' => $this->listes->valeur($objet->etatId),
            'etat_apres' => null === $intervention->etatApresId ? null : $this->listes->valeur($intervention->etatApresId),
            'etats' => $this->listes->valeursActives('stock.etat'),
            'demandeur' => null === $intervention->demandeurId ? null : ['id' => $intervention->demandeurId, 'nom' => $this->tiers->nomDe($intervention->demandeurId)],
            'intervenant' => $nom($intervention->intervenantId, $this->utilisateurs),
            'auteur' => $nom($intervention->creePar, $this->utilisateurs),
            'temps_passe' => ReglesIntervention::formaterTemps($intervention->tempsPasseMin),
            'en_retard' => $intervention->enRetard(new \DateTimeImmutable('today')),
            'erreurs' => $erreurs,
            'saisie' => $requete->toutPost(),
            'historique' => $this->journal->historique(GestionInterventions::TYPE, $intervention->id, 50),
            'pieces' => $this->articles->pieces($intervention->id),
            'choix_pieces' => $intervention->statut->estOuverte() ? $this->articles->choixEnStock() : [],
        ], $requete, $statut);
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, Objet $objet, ?Intervention $intervention, array $valeurs, array $erreurs, ?int $ligne = null, int $statut = 200): Response
    {
        $options = static fn (array $valeurs): array => array_map(static fn ($v): array => ['valeur' => (string) $v->id, 'libelle' => $v->libelle], $valeurs);

        return $this->vues->reponse('@stock/interventions/formulaire.html.twig', [
            'objet' => $objet,
            'intervention' => $intervention,
            'valeurs' => $valeurs + array_fill_keys(self::CHAMPS, ''),
            'erreurs' => $erreurs,
            'ligne' => $ligne,
            'options_types' => $options($this->gestion->valeursProposees('stock.type_intervention', $intervention?->typeId)),
            'options_priorites' => $options($this->gestion->valeursProposees('stock.priorite', $intervention?->prioriteId)),
        ], $requete, $statut);
    }

    /**
     * Ligne de prêt revenue dégradée, de cet objet, sans intervention : sinon ignorée.
     *
     * @return array{id: int, pret_id: int, objet_id: int, commentaire_retour: ?string, intervention_creee_id: ?int}|null
     */
    private function ligneDegradee(Objet $objet, mixed $ligne): ?array
    {
        $id = \is_string($ligne) && ctype_digit($ligne) ? (int) $ligne : 0;
        $l = 0 === $id ? null : $this->prets->ligne($id);
        if (null === $l || $l['objet_id'] !== $objet->id || null !== $l['intervention_creee_id']) {
            return null;
        }
        foreach ($this->prets->lignes($l['pret_id']) as $detail) {
            if ($detail['id'] === $id && $detail['degradee']) {
                return $l;
            }
        }

        return null;
    }

    /** @return array<string, string> */
    private function saisie(Request $requete): array
    {
        $saisie = [];
        foreach (self::CHAMPS as $champ) {
            $valeur = $requete->post($champ);
            $saisie[$champ] = \is_string($valeur) ? $valeur : '';
        }

        return $saisie;
    }

    private function objet(string $code): Objet
    {
        return $this->objets->parCode(mb_strtoupper($code)) ?? throw HttpException::introuvable();
    }

    private function objetDe(Intervention $intervention): Objet
    {
        return $this->objets->parId($intervention->objetId) ?? throw HttpException::introuvable();
    }

    private function trouver(string $id): Intervention
    {
        return $this->interventions->parId((int) $id) ?? throw HttpException::introuvable();
    }
}
