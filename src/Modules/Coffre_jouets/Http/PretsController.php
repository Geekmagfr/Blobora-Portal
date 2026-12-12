<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Http;

use Blobora\Core\Domain\Securite\PermissionsNoyau;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Coffre_jouets\Domain\ReglesPret;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\PretDepot;
use Blobora\Modules\Coffre_jouets\Service\GestionJouets;
use Blobora\Modules\Coffre_jouets\Service\GestionPrets;
use Blobora\Modules\Coffre_jouets\Service\Proches;

/** Prêts (SPECIFICATION §4.5) : liste par onglet, prêter, retour, prolongation. Toutes les routes exigent `coffre_jouets.preter`. */
final class PretsController extends ControleurCoffre
{
    public function __construct(
        Policy $policy,
        PhotoService $photos,
        JouetDepot $jouets,
        private readonly Vues $vues,
        private readonly PretDepot $prets,
        private readonly GestionPrets $gestion,
        private readonly Proches $proches,
        private readonly ListeDepot $listes,
        private readonly Traducteur $traducteur,
    ) {
        parent::__construct($policy, $photos, $jouets);
    }

    public function liste(Request $requete): Response
    {
        $onglet = $requete->query('onglet');
        $onglet = \is_string($onglet) && \in_array($onglet, PretDepot::ONGLETS, true) ? $onglet : 'en_cours';
        $aujourdhui = GestionJouets::aujourdhui()->format('Y-m-d');

        return $this->vues->reponse('@coffre_jouets/prets/liste.html.twig', [
            'onglet' => $onglet,
            'onglets' => PretDepot::ONGLETS,
            'nombres' => $this->prets->nombres($aujourdhui),
            'prets' => $this->prets->liste($onglet, $aujourdhui),
            'aujourdhui' => $aujourdhui,
            'etats' => $this->listes->valeursActives(GestionJouets::LISTES['etat_id']),
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        return $this->formulaire($requete, ['codes' => self::codes($requete)], [], 200);
    }

    public function creer(Request $requete): Response
    {
        $codes = self::codes($requete);
        $retour = $requete->post('retour');
        $depuisFiche = \is_string($retour) && 1 === \count($codes) && 'fiche' === $retour;
        $jouets = $this->jouets->parCodes($codes);
        try {
            $erreurs = $this->gestion->preter($jouets, $requete->toutPost(), $this->utilisateur($requete), $this->policy->autorise($this->utilisateur($requete), PermissionsNoyau::TIERS_CREER));
        } catch (OperationRefusee $e) {
            return $depuisFiche ? $this->rediriger($requete, '/coffre-jouets/jouets/'.$codes[0], $e->cleMessage, 'erreur', $e->parametres)
                : $this->formulaire($requete, $requete->toutPost() + ['codes' => $codes], ['general' => $this->traducteur->t($e->cleMessage, $e->parametres)], 409);
        }
        if ([] !== $erreurs) {
            if ($depuisFiche) {
                $textes = array_map(fn (string $cle): string => $this->traducteur->t($cle), array_values(array_unique($erreurs)));

                return $this->rediriger($requete, '/coffre-jouets/jouets/'.$codes[0].'#pret', 'coffre_jouets.prets.erreurs.saisie', 'erreur', ['erreurs' => implode(' ', $textes)]);
            }

            return $this->formulaire($requete, $requete->toutPost() + ['codes' => $codes], array_map(fn (string $cle): string => $this->traducteur->t($cle), $erreurs), 422);
        }

        return $this->rediriger($requete, $depuisFiche ? '/coffre-jouets/jouets/'.$codes[0] : '/coffre-jouets/prets', 'coffre_jouets.prets.messages.prete', 'succes', ['nombre' => \count($jouets)]);
    }

    public function rendre(Request $requete, string $id): Response
    {
        $p = $this->pret($id);
        try {
            $erreurs = $this->gestion->rendre((int) $p['id'], $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, $this->retour($requete, $p), $e->cleMessage, 'erreur', $e->parametres);
        }
        if ([] !== $erreurs) {
            return $this->rediriger($requete, $this->retour($requete, $p), 'coffre_jouets.prets.erreurs.saisie', 'erreur', ['erreurs' => $this->textes($erreurs)]);
        }

        return $this->rediriger($requete, $this->retour($requete, $p), 'coffre_jouets.prets.messages.rendu', 'succes', ['nom' => (string) $p['jouet_nom']]);
    }

    public function prolonger(Request $requete, string $id): Response
    {
        $p = $this->pret($id);
        $date = $requete->post('retour_prevu');
        try {
            $erreurs = $this->gestion->prolonger((int) $p['id'], \is_string($date) ? $date : '', $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, $this->retour($requete, $p), $e->cleMessage, 'erreur', $e->parametres);
        }
        if ([] !== $erreurs) {
            return $this->rediriger($requete, $this->retour($requete, $p), 'coffre_jouets.prets.erreurs.saisie', 'erreur', ['erreurs' => $this->textes($erreurs)]);
        }

        return $this->rediriger($requete, $this->retour($requete, $p), 'coffre_jouets.prets.messages.prolonge', 'succes', ['nom' => (string) $p['jouet_nom']]);
    }

    /** @return array<string, mixed> */
    private function pret(string $id): array
    {
        return $this->prets->parId((int) $id) ?? throw HttpException::introuvable();
    }

    /** @param array<string, mixed> $p */
    private function retour(Request $requete, array $p): string
    {
        return 'fiche' === $requete->post('retour') ? '/coffre-jouets/jouets/'.$p['jouet_code'] : '/coffre-jouets/prets';
    }

    /** @param array<string, string> $erreurs */
    private function textes(array $erreurs): string
    {
        return implode(' ', array_map(fn (string $cle): string => $this->traducteur->t($cle), array_values(array_unique($erreurs))));
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs messages déjà traduits
     */
    private function formulaire(Request $requete, array $valeurs, array $erreurs, int $statut): Response
    {
        $aujourdhui = GestionJouets::aujourdhui()->format('Y-m-d');
        $texte = static fn (string $cle, string $defaut = ''): string => \is_scalar($valeurs[$cle] ?? null) ? (string) $valeurs[$cle] : $defaut;

        return $this->vues->reponse('@coffre_jouets/prets/formulaire.html.twig', [
            'pretables' => $this->jouets->pretables(),
            'codes' => \is_array($valeurs['codes'] ?? null) ? $valeurs['codes'] : [],
            'tiers' => $this->proches->tousLesTiers(),
            'creer_tiers' => $this->policy->autorise($this->utilisateur($requete), PermissionsNoyau::TIERS_CREER),
            'valeurs' => ['tiers_id' => $texte('tiers_id'), 'proche_nom' => $texte('proche_nom'), 'proche_prenom' => $texte('proche_prenom'),
                'date_debut' => $texte('date_debut', $aujourdhui), 'retour_prevu' => $texte('retour_prevu', ReglesPret::retourPropose($aujourdhui, $this->gestion->duree())), 'commentaire' => $texte('commentaire')],
            'aujourdhui' => $aujourdhui,
            'erreurs' => $erreurs,
        ], $requete, $statut);
    }
}
