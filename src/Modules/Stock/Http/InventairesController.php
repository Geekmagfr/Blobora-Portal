<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Inventaire\DecisionInventaire;
use PortailAsso\Modules\Stock\Domain\Inventaire\Inventaire;
use PortailAsso\Modules\Stock\Infrastructure\InventaireDepot;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;
use PortailAsso\Modules\Stock\Service\GestionInventaires;

/**
 * Inventaire d'un lieu (SPECIFICATION.md §12.3) : ouverture, pointage par scan
 * ou bouton, comptage des pièces (stock.inventaire.pointer, bénévole) ; clôture
 * avec décisions et annulation (stock.inventaire.cloturer, gestionnaire).
 */
final class InventairesController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly InventaireDepot $inventaires,
        private readonly GestionInventaires $gestion,
        private readonly LieuDepot $lieux,
        private readonly JournalLecteur $journal,
    ) {
    }

    public function liste(Request $requete): Response
    {
        return $this->afficherListe($requete);
    }

    /** @param array<string, string> $erreurs */
    private function afficherListe(Request $requete, array $erreurs = [], int $statut = 200): Response
    {
        return $this->vues->reponse('@stock/inventaires/liste.html.twig', [
            'inventaires' => $this->inventaires->liste(),
            'lieux' => array_values(array_filter($this->lieux->tous(), static fn ($l): bool => $l->actif)),
            'erreurs' => $erreurs,
        ], $requete, $statut);
    }

    public function ouvrir(Request $requete): Response
    {
        [$id, $erreurs] = $this->gestion->ouvrir($requete->toutPost(), $this->utilisateur($requete));
        if (null === $id) {
            return $this->afficherListe($requete, $erreurs, 422);
        }

        return $this->rediriger($requete, '/inventaires/'.$id, 'stock.inventaires.messages.ouvert');
    }

    public function fiche(Request $requete, string $id): Response
    {
        return $this->afficher($requete, $this->trouver($id));
    }

    public function pointer(Request $requete, string $id): Response
    {
        $inventaire = $this->trouver($id);
        try {
            [$cle, $parametres] = $this->gestion->pointer($inventaire, $requete->post('code'), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/inventaires/'.$inventaire->id, $e->cleMessage, 'erreur');
        }
        $type = str_ends_with($cle, '.trouve') || str_ends_with($cle, '.ailleurs') ? 'succes' : 'info';
        $camera = '1' === $requete->post('camera') ? '?camera=1' : '';

        return $this->rediriger($requete, '/inventaires/'.$inventaire->id.$camera.'#scan', $cle, $type, $parametres);
    }

    public function depointer(Request $requete, string $id, string $objet): Response
    {
        $inventaire = $this->trouver($id);
        try {
            $this->gestion->depointer($inventaire, (int) $objet);
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/inventaires/'.$inventaire->id, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/inventaires/'.$inventaire->id.'#objets', 'stock.inventaires.messages.depointe');
    }

    public function compter(Request $requete, string $id): Response
    {
        $inventaire = $this->trouver($id);
        try {
            $erreurs = $this->gestion->compter($inventaire, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/inventaires/'.$inventaire->id, $e->cleMessage, 'erreur');
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, $inventaire, $erreurs, 422);
        }

        return $this->rediriger($requete, '/inventaires/'.$inventaire->id.'#articles', 'stock.inventaires.messages.compte');
    }

    public function cloture(Request $requete, string $id): Response
    {
        return $this->recapitulatif($requete, $this->trouver($id));
    }

    public function cloturer(Request $requete, string $id): Response
    {
        $inventaire = $this->trouver($id);
        try {
            [$erreurs, $bilan] = $this->gestion->cloturer($inventaire, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->recapitulatif($requete, $this->trouver($id), ['general' => $e->cleMessage], $e->parametres, 409);
        }
        if ([] !== $erreurs) {
            return $this->recapitulatif($requete, $inventaire, $erreurs, [], 422);
        }

        return $this->rediriger($requete, '/inventaires/'.$inventaire->id, 'stock.inventaires.messages.clos', 'succes', $bilan);
    }

    public function annuler(Request $requete, string $id): Response
    {
        $inventaire = $this->trouver($id);
        try {
            $this->gestion->annuler($inventaire, $requete->post('version'), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/inventaires/'.$inventaire->id, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/inventaires', 'stock.inventaires.messages.annule');
    }

    /** @param array<string, string> $erreurs */
    private function afficher(Request $requete, Inventaire $inventaire, array $erreurs = [], int $statut = 200): Response
    {
        $objets = $this->inventaires->objets($inventaire->id);

        return $this->vues->reponse('@stock/inventaires/fiche.html.twig', [
            'inventaire' => $inventaire,
            'lieu' => $this->lieux->parId($inventaire->lieuId),
            'a_trouver' => array_values(array_filter($objets, static fn (array $o): bool => $o['attendu'] && !$o['trouve'])),
            'trouves' => array_values(array_filter($objets, static fn (array $o): bool => $o['attendu'] && $o['trouve'])),
            'ailleurs' => array_values(array_filter($objets, static fn (array $o): bool => !$o['attendu'] && $o['lieu_actuel_id'] !== $inventaire->lieuId)),
            // Non attendus mais enregistrés ici : prêtés à l'ouverture (retour à enregistrer ?).
            'imprevus' => array_values(array_filter($objets, static fn (array $o): bool => !$o['attendu'] && $o['lieu_actuel_id'] === $inventaire->lieuId)),
            'articles' => $this->inventaires->articles($inventaire->id, $inventaire->lieuId),
            'saisie' => $requete->toutPost(),
            'erreurs' => $erreurs,
            'camera' => '1' === $requete->query('camera'),
            'historique' => $this->journal->historique(GestionInventaires::TYPE, $inventaire->id, 20),
        ], $requete, $statut);
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, string|int> $parametres
     */
    private function recapitulatif(Request $requete, Inventaire $inventaire, array $erreurs = [], array $parametres = [], int $statut = 200): Response
    {
        if (!$inventaire->estEnCours()) {
            return $this->rediriger($requete, '/inventaires/'.$inventaire->id, 'stock.inventaires.erreurs.termine', 'erreur');
        }
        $objets = $this->inventaires->objets($inventaire->id);
        $manquants = array_values(array_filter($objets, static fn (array $o): bool => $o['attendu'] && !$o['trouve']));
        $ailleurs = array_values(array_filter($objets, static fn (array $o): bool => !$o['attendu'] && $o['lieu_actuel_id'] !== $inventaire->lieuId));
        $articles = array_values(array_filter($this->inventaires->articles($inventaire->id, $inventaire->lieuId), static fn (array $a): bool => null !== $a['comptee']));

        return $this->vues->reponse('@stock/inventaires/cloture.html.twig', [
            'inventaire' => $inventaire,
            'lieu' => $this->lieux->parId($inventaire->lieuId),
            'manquants' => array_map(static fn (array $o): array => $o + ['decisions' => array_map(static fn (DecisionInventaire $d): string => $d->value, DecisionInventaire::pourManquant($o['confie']))], $manquants),
            'ailleurs' => $ailleurs,
            'articles' => $articles,
            'non_comptes' => \count($this->inventaires->articles($inventaire->id, $inventaire->lieuId)) - \count($articles),
            'lieux' => array_values(array_filter($this->lieux->tous(), static fn ($l): bool => $l->actif && $l->id !== $inventaire->lieuId)),
            'saisie' => $requete->toutPost(),
            'erreurs' => $erreurs,
            'parametres' => $parametres,
        ], $requete, $statut);
    }

    private function trouver(string $id): Inventaire
    {
        return $this->inventaires->parId((int) $id) ?? throw HttpException::introuvable();
    }
}
