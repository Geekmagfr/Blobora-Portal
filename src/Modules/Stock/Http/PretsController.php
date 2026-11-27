<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Domain\Adhesion\AdhesionsInterface;
use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Disponibilite;
use PortailAsso\Modules\Stock\Domain\Pret\Pret;
use PortailAsso\Modules\Stock\Domain\Pret\ReglesPret;
use PortailAsso\Modules\Stock\Domain\Pret\StatutPret;
use PortailAsso\Modules\Stock\Domain\Regroupement\Regroupement;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\PretDepot;
use PortailAsso\Modules\Stock\Infrastructure\RegroupementDepot;
use PortailAsso\Modules\Stock\Service\GestionPrets;

/**
 * Prêts (SPECIFICATION.md §9) : liste filtrée, formulaire « Prêter » (plusieurs
 * objets, emprunteur existant ou créé sur place), fiche avec les actions
 * Remettre, Retour, Prolonger, Annuler, Caution rendue.
 */
final class PretsController extends ControleurAbstrait
{
    private const CHAMPS = ['emprunteur', 'tiers_nom', 'tiers_prenom', 'tiers_telephone', 'tiers_email', 'date_debut', 'date_retour_prevue', 'caution_montant', 'caution_mode', 'commentaire'];

    /** Lignes « objet » vides proposées en plus des objets déjà choisis (sans JavaScript). */
    private const LIGNES_LIBRES = 3;

    public function __construct(
        private readonly Vues $vues,
        private readonly GestionPrets $gestion,
        private readonly PretDepot $prets,
        private readonly ObjetDepot $objets,
        private readonly TiersDepot $tiers,
        private readonly ListeDepot $listes,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly JournalLecteur $journal,
        private readonly RegroupementDepot $regroupements,
        private readonly AdhesionsInterface $adhesions,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $filtre = \is_string($requete->query('filtre')) && \in_array($requete->query('filtre'), PretDepot::FILTRES, true) ? $requete->query('filtre') : 'actifs';
        $q = \is_string($requete->query('q')) ? mb_substr(trim($requete->query('q')), 0, 100) : '';
        $page = max(1, (int) (\is_string($requete->query('page')) ? $requete->query('page') : 1));
        $jour = $this->gestion->aujourdhui();
        [$lignes, $total] = $this->prets->rechercher(['filtre' => $filtre, 'q' => $q], $page, $jour);

        return $this->vues->reponse('@stock/prets/liste.html.twig', [
            'lignes' => $lignes,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / PretDepot::PAR_PAGE)),
            'filtre' => $filtre,
            'filtres' => PretDepot::FILTRES,
            'q' => $q,
            'aujourdhui' => $jour,
            'compteurs' => $this->prets->compteurs($jour),
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        $jour = $this->gestion->aujourdhui();
        $code = $requete->query('objet');
        $codes = ReglesPret::codes(\is_string($code) || \is_array($code) ? $code : '');
        // « Prêter l'ensemble » : objets disponibles du kit ; les autres sont signalés (décision du 20/11/2026).
        $ensemble = $this->ensemble($requete->query('ensemble'));
        if (null !== $ensemble) {
            $codes = array_column(array_filter($this->regroupements->objets($ensemble->id), static fn (array $o): bool => Disponibilite::Disponible->value === $o['disponibilite']), 'code');
        }

        $emprunteur = $requete->query('emprunteur');

        return $this->formulaire($requete, [
            'emprunteur' => \is_string($emprunteur) && 1 === preg_match('/^[1-9]\d{0,18}$/', $emprunteur) ? $emprunteur : '',
            'ensemble' => $ensemble->code ?? '',
            'objets' => $codes,
            'date_debut' => $jour->format('Y-m-d'),
            'date_retour_prevue' => $jour->modify('+'.ReglesPret::DUREE_PAR_DEFAUT.' days')->format('Y-m-d'),
        ], [], []);
    }

    public function creer(Request $requete): Response
    {
        $saisie = $requete->toutPost();
        try {
            [$id, $erreurs, $doublons] = $this->gestion->creer($saisie, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $this->valeurs($requete), ['general' => $e->cleMessage], [], 409);
        }
        if (null === $id) {
            return $this->formulaire($requete, $this->valeurs($requete), $erreurs, $doublons, 422);
        }

        return $this->rediriger($requete, '/prets/'.$id, null === ($p = $this->prets->parId($id)) || StatutPret::Reserve !== $p->statut ? 'stock.prets.messages.cree' : 'stock.prets.messages.reserve');
    }

    public function fiche(Request $requete, string $id): Response
    {
        return $this->afficher($requete, $this->trouver($id));
    }

    public function remettre(Request $requete, string $id): Response
    {
        $pret = $this->trouver($id);

        return $this->executer($requete, $pret, fn () => $this->gestion->remettre($pret, $requete->toutPost(), $this->utilisateur($requete)), 'stock.prets.messages.remis');
    }

    public function annuler(Request $requete, string $id): Response
    {
        $pret = $this->trouver($id);

        return $this->executer($requete, $pret, fn () => $this->gestion->annuler($pret, $requete->toutPost(), $this->utilisateur($requete)), 'stock.prets.messages.annule');
    }

    public function caution(Request $requete, string $id): Response
    {
        $pret = $this->trouver($id);

        return $this->executer($requete, $pret, fn () => $this->gestion->rendreCaution($pret, $requete->toutPost(), $this->utilisateur($requete)), 'stock.prets.messages.caution_rendue');
    }

    public function prolonger(Request $requete, string $id): Response
    {
        $pret = $this->trouver($id);
        try {
            $erreurs = $this->gestion->prolonger($pret, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $this->trouver($id), ['general' => $e->cleMessage], 409);
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, $pret, $erreurs, 422);
        }

        return $this->rediriger($requete, '/prets/'.$pret->id, 'stock.prets.messages.prolonge');
    }

    public function retour(Request $requete, string $id): Response
    {
        $pret = $this->trouver($id);
        try {
            [$erreurs, $degrades] = $this->gestion->retourner($pret, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $this->trouver($id), ['general' => $e->cleMessage], 409);
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, $pret, $erreurs, 422);
        }
        $apres = $this->trouver($id);
        $message = StatutPret::Clos === $apres->statut ? 'stock.prets.messages.clos' : 'stock.prets.messages.retour_partiel';
        if ([] !== $degrades) {
            // Décision du 20/11/2026 : l'état est mis à jour, un avis signale la dégradation et la
            // fiche du prêt propose « Créer l'intervention » pour chaque objet concerné (phase 11).
            return $this->rediriger($requete, '/prets/'.$apres->id, 'stock.prets.messages.degrade', 'alerte', ['codes' => implode(', ', $degrades)]);
        }

        return $this->rediriger($requete, '/prets/'.$apres->id, $message);
    }

    private function executer(Request $requete, Pret $pret, \Closure $operation, string $message): Response
    {
        try {
            $operation();
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $this->trouver((string) $pret->id), ['general' => $e->cleMessage], 409);
        }

        return $this->rediriger($requete, '/prets/'.$pret->id, $message);
    }

    /** @param array<string, string> $erreurs */
    private function afficher(Request $requete, Pret $pret, array $erreurs = [], int $statut = 200): Response
    {
        $jour = $this->gestion->aujourdhui();
        $mode = null === $pret->cautionModeId ? null : $this->listes->valeur($pret->cautionModeId);
        $auteur = $this->utilisateurs->parId($pret->creePar);

        return $this->vues->reponse('@stock/prets/fiche.html.twig', [
            'adhesion' => $this->alertesAdhesion([$pret->tiersId], [], '/prets/'.$pret->id)[$pret->tiersId] ?? null,
            'pret' => $pret,
            'emprunteur' => ['id' => $pret->tiersId, 'nom' => $this->tiers->nomDe($pret->tiersId)],
            'lignes' => $this->prets->lignes($pret->id),
            'etats' => $this->listes->valeursActives('stock.etat'),
            'caution_mode' => $mode?->libelle,
            'ensemble' => $this->prets->ensembleDe($pret->id),
            'auteur' => $auteur?->nomAffiche,
            'en_retard' => $pret->enRetard($jour),
            'a_remettre' => $pret->aRemettre($jour),
            'aujourdhui' => $jour,
            'erreurs' => $erreurs,
            'saisie' => $requete->toutPost(),
            'historique' => $this->journal->historique(GestionPrets::TYPE, $pret->id, 50),
        ], $requete, $statut);
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     * @param list<array{id: int, nom: string}> $doublons
     */
    private function formulaire(Request $requete, array $valeurs, array $erreurs, array $doublons, int $statut = 200): Response
    {
        $objetsChoisis = \is_array($valeurs['objets'] ?? null) ? $valeurs['objets'] : [];
        $refuses = [];
        foreach ($erreurs as $cle => $message) {
            if (str_starts_with($cle, 'objets.')) {
                $refuses[] = ['code' => substr($cle, \strlen('objets.')), 'message' => $message];
            }
        }
        $designations = [];
        foreach ($objetsChoisis as $code) {
            $objet = $this->objets->parCode($code);
            $designations[$code] = $objet?->designation;
        }

        $emprunteurs = $this->tiers->choix(null);

        return $this->vues->reponse('@stock/prets/formulaire.html.twig', [
            'valeurs' => $valeurs + array_fill_keys(self::CHAMPS, ''),
            'objets_choisis' => $objetsChoisis,
            'designations' => $designations,
            'lignes_libres' => self::LIGNES_LIBRES,
            'objets_refuses' => $refuses,
            'pretables' => $this->objets->pretables(),
            'options_emprunteurs' => $emprunteurs,
            'adhesions' => $this->alertesAdhesion(array_map(static fn (array $o): int => (int) $o['valeur'], $emprunteurs), $objetsChoisis),
            'modes_caution' => array_map(static fn ($v): array => ['valeur' => (string) $v->id, 'libelle' => $v->libelle], $this->listes->valeursActives('stock.mode_caution')),
            'erreurs' => $erreurs,
            'doublons' => $doublons,
            'aujourdhui' => $this->gestion->aujourdhui()->format('Y-m-d'),
            'ensemble' => $this->ensemble($valeurs['ensemble'] ?? null),
            'ensemble_absents' => null === ($e = $this->ensemble($valeurs['ensemble'] ?? null)) ? []
                : array_values(array_filter($this->regroupements->objets($e->id), static fn (array $o): bool => !\in_array($o['code'], $objetsChoisis, true))),
        ], $requete, $statut);
    }

    /** @return array<string, mixed> */
    private function valeurs(Request $requete): array
    {
        $valeurs = [];
        foreach (self::CHAMPS as $champ) {
            $valeur = $requete->post($champ);
            $valeurs[$champ] = \is_string($valeur) ? $valeur : '';
        }
        $valeurs['objets'] = ReglesPret::codes($requete->post('objets'));
        $valeurs['ensemble'] = $this->ensemble($requete->post('ensemble'))->code ?? '';
        $valeurs['tiers_informee'] = null !== $requete->post('tiers_informee');

        return $valeurs;
    }

    /** Ensemble actif désigné par son code, ou null. */
    private function ensemble(mixed $code): ?Regroupement
    {
        $r = \is_string($code) && '' !== $code ? $this->regroupements->parCode($code) : null;

        return null !== $r && $r->estEnsemble() && $r->estActif() ? $r : null;
    }

    private function trouver(string $id): Pret
    {
        return $this->prets->parId((int) $id) ?? throw HttpException::introuvable();
    }

    /**
     * Emprunteurs qui ne sont pas à jour de cotisation (module Adhérents actif) :
     * texte de l'alerte et adresse « Adhérer maintenant », qui revient au prêt
     * (modules/adherents/SPECIFICATION.md §4.6). Le prêt reste possible.
     *
     * @param list<int> $tiersIds
     * @param list<string> $objets objets déjà choisis, retrouvés au retour
     *
     * @return array<int, array{texte: string, url: ?string}>
     */
    private function alertesAdhesion(array $tiersIds, array $objets, ?string $retour = null): array
    {
        if (!$this->adhesions->disponible() || [] === $tiersIds) {
            return [];
        }
        $alertes = [];
        foreach ($this->adhesions->statuts($tiersIds) as $id => $statut) {
            if ($statut['a_jour']) {
                continue;
            }
            $texte = null === $statut['fin'] ? $this->traducteur->t('stock.prets.adhesion.jamais')
                : $this->traducteur->t('stock.prets.adhesion.expiree', ['date' => (new \DateTimeImmutable($statut['fin']))->format('d/m/Y')]);
            $alertes[$id] = ['texte' => $texte, 'url' => $this->adhesions->adresseAdherer($id, $retour ?? '/prets/nouveau?'.http_build_query(['emprunteur' => $id, 'objet' => $objets]))];
        }

        return $alertes;
    }
}
