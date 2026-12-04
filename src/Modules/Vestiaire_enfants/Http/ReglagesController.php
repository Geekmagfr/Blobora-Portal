<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Domain\Age;
use Blobora\Modules\Vestiaire_enfants\Domain\Listes;
use Blobora\Modules\Vestiaire_enfants\Domain\Palette;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\EnfantDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\ValeurDepot;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionEnfants;
use Blobora\Modules\Vestiaire_enfants\Service\GestionListes;

/** Administration → Garde-robe : foyers, enfants et listes (SPECIFICATION §4.1). */
final class ReglagesController extends ControleurVestiaire
{
    public function __construct(
        Foyers $foyers,
        Policy $policy,
        PhotoService $photos,
        private readonly Vues $vues,
        private readonly EnfantDepot $enfants,
        private readonly ValeurDepot $valeurs,
        private readonly GestionEnfants $gestionEnfants,
        private readonly GestionListes $gestionListes,
    ) {
        parent::__construct($foyers, $policy, $photos);
    }

    public function page(Request $requete): Response
    {
        $aujourdhui = new \DateTimeImmutable('today');
        $enfants = array_map(static fn (array $e): array => $e + ['age' => Age::depuis(null === $e['date_naissance'] ? null : new \DateTimeImmutable($e['date_naissance']), $aujourdhui)], $this->enfants->tous());
        $comptes = [];
        foreach (Listes::TYPES as $liste) {
            $comptes[$liste] = \count($this->valeurs->deLaListe($liste));
        }

        return $this->vues->reponse('@vestiaire_enfants/reglages/page.html.twig', [
            'foyers' => $this->foyers->tous(),
            'comptes_disponibles' => $this->foyers->comptesDisponibles(),
            'couleur_suggeree' => $this->foyers->couleurSuggeree(),
            'palette' => Palette::COULEURS,
            'enfants' => $enfants,
            'listes' => $comptes,
        ], $requete);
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

    public function nouvelEnfant(Request $requete): Response
    {
        return $this->formulaireEnfant($requete, null, ['actif' => '1'], []);
    }

    public function creerEnfant(Request $requete): Response
    {
        $erreurs = $this->gestionEnfants->enregistrer(null, $requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->formulaireEnfant($requete, null, $requete->toutPost(), $erreurs, 422);
        }

        return $this->rediriger($requete, '/admin/vestiaire-enfants#enfants', 'vestiaire_enfants.enfants.messages.cree');
    }

    public function enfant(Request $requete, string $id): Response
    {
        $e = $this->enfants->parId((int) $id) ?? throw self::introuvable();

        return $this->formulaireEnfant($requete, $e, ['prenom' => $e['prenom'], 'date_naissance' => (string) $e['date_naissance'], 'actif' => $e['actif'] ? '1' : '',
            'version' => (string) $e['version'], 'foyers' => array_map('strval', $e['foyers'])], []);
    }

    public function enregistrerEnfant(Request $requete, string $id): Response
    {
        $e = $this->enfants->parId((int) $id) ?? throw self::introuvable();
        try {
            $erreurs = $this->gestionEnfants->enregistrer($e['id'], $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $x) {
            $erreurs = ['general' => $x->cleMessage];
        }
        if ([] !== $erreurs) {
            return $this->formulaireEnfant($requete, $e, $requete->toutPost(), $erreurs, isset($erreurs['general']) ? 409 : 422);
        }

        return $this->rediriger($requete, '/admin/vestiaire-enfants#enfants', 'vestiaire_enfants.enfants.messages.enregistre');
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

    /**
     * @param array<string, mixed>|null $enfant
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaireEnfant(Request $requete, ?array $enfant, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        $foyers = \is_array($valeurs['foyers'] ?? null) ? array_map('strval', $valeurs['foyers']) : [];
        unset($valeurs['foyers'], $valeurs['_csrf']);

        return $this->vues->reponse('@vestiaire_enfants/reglages/enfant.html.twig', [
            'enfant' => $enfant,
            'valeurs' => array_map(static fn (mixed $x): string => \is_scalar($x) ? (string) $x : '', $valeurs),
            'foyers_coches' => $foyers,
            'erreurs' => $erreurs,
            'foyers' => $this->annuaire(),
            'aujourdhui' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
        ], $requete, $statut);
    }
}
