<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Http;

use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Domain\Listes;
use Blobora\Modules\Vestiaire_enfants\Domain\Palette;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\ValeurDepot;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionListes;
use Blobora\Modules\Vestiaire_enfants\Service\RepriseEnfants;

/** Administration → Vestiaire des enfants : foyers, listes, et reprise des enfants dans Famille (SPECIFICATION §4.1, VDE-03). */
final class ReglagesController extends ControleurVestiaire
{
    public function __construct(
        Foyers $foyers,
        Policy $policy,
        PhotoService $photos,
        private readonly Vues $vues,
        private readonly RepriseEnfants $reprise,
        private readonly EnfantsInterface $referentiel,
        private readonly ValeurDepot $valeurs,
        private readonly GestionListes $gestionListes,
    ) {
        parent::__construct($foyers, $policy, $photos);
    }

    public function page(Request $requete): Response
    {
        $comptes = [];
        foreach (Listes::TYPES as $liste) {
            $comptes[$liste] = \count($this->valeurs->deLaListe($liste));
        }

        return $this->vues->reponse('@vestiaire_enfants/reglages/page.html.twig', [
            'foyers' => $this->foyers->tous(),
            'comptes_disponibles' => $this->foyers->comptesDisponibles(),
            'couleur_suggeree' => $this->foyers->couleurSuggeree(),
            'palette' => Palette::COULEURS,
            'reprise' => $this->reprise->etat(),
            'adresse_famille' => $this->referentiel->adresseGestion(),
            'listes' => $comptes,
        ], $requete);
    }

    /** Relance la reprise des enfants (VDE-03, §3.3) ; le bilan s'affiche en message. */
    public function relancerReprise(Request $requete): Response
    {
        $bilan = $this->reprise->reprendre($this->utilisateur($requete));
        if ([] !== $bilan['erreurs']) {
            return $this->rediriger($requete, '/admin/vestiaire-enfants#reprise', $bilan['erreurs'][0], 'erreur');
        }

        return $this->rediriger($requete, '/admin/vestiaire-enfants#reprise', 'vestiaire_enfants.reprise.messages.bilan', 'succes',
            ['crees' => $bilan['crees'], 'rapproches' => $bilan['rapproches']]);
    }

    /** Anciennes adresses des enfants du Vestiaire : les enfants se gèrent dans Famille. */
    public function versFamille(Request $requete): Response
    {
        return Response::redirection($this->referentiel->adresseGestion() ?? '/vestiaire-enfants');
    }

    public function inscrireFoyer(Request $requete): Response
    {
        $compte = $requete->post('utilisateur');
        $couleur = $requete->post('couleur');
        try {
            $this->foyers->inscrire(\is_string($compte) && ctype_digit($compte) ? (int) $compte : 0, \is_string($couleur) ? $couleur : '', $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/vestiaire-enfants#foyers', $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/admin/vestiaire-enfants#foyers', 'vestiaire_enfants.foyers.messages.inscrit');
    }

    public function modifierFoyer(Request $requete, string $id): Response
    {
        $couleur = $requete->post('couleur');
        try {
            $this->foyers->modifier((int) $id, (int) $requete->post('version', '0'), \is_string($couleur) ? $couleur : '', '1' === $requete->post('actif'), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/vestiaire-enfants#foyers', $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/admin/vestiaire-enfants#foyers', 'vestiaire_enfants.foyers.messages.enregistre');
    }

    public function liste(Request $requete, string $liste): Response
    {
        return $this->vues->reponse('@vestiaire_enfants/reglages/liste.html.twig', [
            'liste' => $liste,
            'valeurs' => $this->valeurs->deLaListe($liste),
            'grilles' => 'categorie' === $liste ? Listes::GRILLES_CATEGORIE : ('taille' === $liste ? Listes::GRILLES : []),
            'max' => Listes::LOT_MAX,
        ], $requete);
    }

    public function ajouterValeurs(Request $requete, string $liste): Response
    {
        $saisie = $requete->post('valeurs');
        $grille = $requete->post('grille');
        try {
            $r = $this->gestionListes->ajouter($liste, \is_string($saisie) ? $saisie : '', \is_string($grille) && '' !== $grille ? $grille : null, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/vestiaire-enfants/listes/'.$liste, $e->cleMessage, 'erreur', $e->parametres);
        }
        if ([] === $r['ajoutees']) {
            return $this->rediriger($requete, '/admin/vestiaire-enfants/listes/'.$liste, 'vestiaire_enfants.listes.messages.rien', 'erreur', ['ignorees' => implode(', ', $r['ignorees'])]);
        }

        return $this->rediriger($requete, '/admin/vestiaire-enfants/listes/'.$liste, [] === $r['ignorees'] ? 'vestiaire_enfants.listes.messages.ajoutees' : 'vestiaire_enfants.listes.messages.ajoutees_ignorees', 'succes',
            ['ajoutees' => implode(', ', $r['ajoutees']), 'ignorees' => implode(', ', $r['ignorees'])]);
    }

    public function modifierValeur(Request $requete, string $id): Response
    {
        $valeur = $this->valeurs->parId((int) $id) ?? throw self::introuvable();
        $libelle = $requete->post('libelle');
        $grille = $requete->post('grille');
        try {
            $this->gestionListes->modifier((int) $id, (int) $requete->post('version', '0'), \is_string($libelle) ? $libelle : '', \is_string($grille) && '' !== $grille ? $grille : null,
                '1' === $requete->post('actif'), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/vestiaire-enfants/listes/'.$valeur['liste'], $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/admin/vestiaire-enfants/listes/'.$valeur['liste'], 'vestiaire_enfants.listes.messages.enregistree');
    }

    public function monterValeur(Request $requete, string $id): Response
    {
        return $this->deplacer($requete, (int) $id, -1);
    }

    public function descendreValeur(Request $requete, string $id): Response
    {
        return $this->deplacer($requete, (int) $id, 1);
    }

    public function supprimerValeur(Request $requete, string $id): Response
    {
        $valeur = $this->valeurs->parId((int) $id) ?? throw self::introuvable();
        try {
            $this->gestionListes->supprimer((int) $id, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/vestiaire-enfants/listes/'.$valeur['liste'], $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/admin/vestiaire-enfants/listes/'.$valeur['liste'], 'vestiaire_enfants.listes.messages.supprimee', 'succes', ['libelle' => $valeur['libelle']]);
    }

    private function deplacer(Request $requete, int $id, int $sens): Response
    {
        $valeur = $this->valeurs->parId($id) ?? throw self::introuvable();
        $this->gestionListes->deplacer($id, $sens);

        return $this->rediriger($requete, '/admin/vestiaire-enfants/listes/'.$valeur['liste'].'#valeur-'.$id);
    }
}
