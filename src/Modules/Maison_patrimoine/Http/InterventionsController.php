<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\Televersements;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Maison_patrimoine\Domain\Montant;
use Blobora\Modules\Maison_patrimoine\Domain\Rattachement;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EntretienDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EquipementDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\InterventionDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionInterventions;
use Blobora\Modules\Maison_patrimoine\Service\GestionPhotos;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;

/**
 * Interventions et leurs photos (SPECIFICATION §6) : mêmes écrans pour un équipement et
 * pour un chantier ; la classe fille dit de quelle fiche parle l'adresse.
 */
abstract class InterventionsController extends ControleurMaison
{
    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        protected readonly EquipementDepot $equipements,
        private readonly Vues $vues,
        private readonly InterventionDepot $interventions,
        private readonly EntretienDepot $entretiens,
        private readonly GestionInterventions $gestion,
        private readonly TiersDepot $tiers,
        private readonly PhotoService $photos,
        private readonly Images $images,
        private readonly Kernel $kernel,
        private readonly Traducteur $traducteur,
    ) {
        parent::__construct($policy, $chantiers);
    }

    /** Fiche de l'adresse, hors corbeille ; 404 sinon. */
    abstract protected function rattachement(string $code): Rattachement;

    public function nouvelle(Request $requete, string $code): Response
    {
        $r = $this->rattachement($code);
        $valeurs = ['date_intervention' => Saisie::aujourdhui()->format('Y-m-d')];
        $entretien = $requete->query('entretien');
        if ($r->estEquipement() && \is_string($entretien) && ctype_digit($entretien)) {
            $m = $this->entretiens->parId((int) $entretien, $r->id);
            $valeurs += null === $m ? [] : ['entretien_id' => (string) $m['id'], 'description' => (string) $m['operation']];
        }

        return $this->formulaire($requete, $r, null, $valeurs, [], 200);
    }

    public function creer(Request $requete, string $code): Response
    {
        $r = $this->rattachement($code);
        [$id, $erreurs] = self::surFiche(fn (): array => $this->gestion->creer($r, $requete->toutPost(), $this->utilisateur($requete), $this->refuserCout($requete)));
        if (null === $id) {
            return $this->formulaire($requete, $r, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, $r->adresse('#intervention-'.$id), 'maison_patrimoine.interventions.messages.ajoutee');
    }

    public function edition(Request $requete, string $code, string $id): Response
    {
        [$r, $i] = $this->trouver($code, $id);

        return $this->afficher($requete, $r, $i, [], 200);
    }

    public function enregistrer(Request $requete, string $code, string $id): Response
    {
        [$r, $i] = $this->trouver($code, $id);
        try {
            $erreurs = self::surFiche(fn (): array => $this->gestion->modifier($r, $i, $requete->toutPost(), $this->utilisateur($requete), $this->refuserCout($requete)));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $r, $i, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $r, $i, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, $r->adresse('#intervention-'.$id), 'maison_patrimoine.interventions.messages.enregistree');
    }

    public function supprimer(Request $requete, string $code, string $id): Response
    {
        [$r, $i] = $this->trouver($code, $id);
        try {
            $this->gestion->supprimer($r, $i, $this->utilisateur($requete), $this->finances($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, $r->adresse('#interventions'), $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, $r->adresse('#interventions'), 'maison_patrimoine.interventions.messages.supprimee');
    }

    public function ajouterPhotos(Request $requete, string $code, string $id): Response
    {
        [$r, $i] = $this->trouver($code, $id);
        $fichiers = Televersements::choisis($requete->fichiers(), ['photos', 'photo'], GestionPhotos::PAR_ENVOI + 1);
        if ([] === $fichiers || \count($fichiers) > GestionPhotos::PAR_ENVOI) {
            return $this->afficher($requete, $r, $i, ['photos' => 'maison_patrimoine.photos.erreurs.'.([] === $fichiers ? 'aucune' : 'trop')], 422);
        }
        $retour = $r->adresse('/interventions/'.$id.'/modifier#photos');
        try {
            [$nombre, $refus] = $this->gestion->ajouterPhotos($r, $i, $fichiers, $this->utilisateur($requete), Environnement::Test !== $this->kernel->config()->environnement());
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, $retour, $e->cleMessage, 'erreur', $e->parametres);
        }
        if (null !== $refus) {
            return $this->rediriger($requete, $retour, 'maison_patrimoine.photos.erreurs.refus', 'erreur', ['nombre' => $nombre, 'raison' => $this->traducteur->t($refus->cleMessage, $refus->parametres)]);
        }

        return $this->rediriger($requete, $retour, 'maison_patrimoine.photos.messages.ajoutees', 'succes', ['nombre' => $nombre]);
    }

    public function supprimerPhoto(Request $requete, string $code, string $id, string $photo): Response
    {
        [$r, $i] = $this->trouver($code, $id);
        if (!$this->gestion->retirerPhoto($r, $i, (int) $photo, $this->utilisateur($requete))) {
            throw HttpException::introuvable();
        }

        return $this->rediriger($requete, $r->adresse('/interventions/'.$id.'/modifier#photos'), 'maison_patrimoine.photos.messages.supprimee');
    }

    public function image(Request $requete, string $code, string $id, string $uuid): Response
    {
        [, $i] = $this->trouver($code, $id);

        return $this->images->servir($requete, $this->gestion->photos((int) $i['id']), $uuid, false);
    }

    public function miniature(Request $requete, string $code, string $id, string $uuid): Response
    {
        [, $i] = $this->trouver($code, $id);

        return $this->images->servir($requete, $this->gestion->photos((int) $i['id']), $uuid, true);
    }

    /** Un coût envoyé sans la permission `finances` est refusé, et non ignoré (§13). */
    private function refuserCout(Request $requete): bool
    {
        $finances = $this->finances($requete);
        if (!$finances && \array_key_exists('cout', $requete->toutPost())) {
            throw HttpException::interdit();
        }

        return $finances;
    }

    /**
     * Une intervention n'est trouvée que sur sa propre fiche.
     *
     * @return array{0: Rattachement, 1: array<string, mixed>}
     */
    private function trouver(string $code, string $id): array
    {
        $r = $this->rattachement($code);

        return [$r, $this->interventions->parId((int) $id, $r) ?? throw HttpException::introuvable()];
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, string> $erreurs
     */
    private function afficher(Request $requete, Rattachement $r, array $i, array $erreurs, int $statut): Response
    {
        $valeurs = array_map(static fn (mixed $v): string => (string) $v, $i);
        if ($this->finances($requete)) {
            $valeurs['cout'] = Montant::saisie($this->gestion->cout($r, (int) $i['id']));
        }

        return $this->formulaire($requete, $r, $i, $valeurs, $erreurs, $statut);
    }

    /**
     * @param array<string, mixed>|null $i intervention modifiée
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, Rattachement $r, ?array $i, array $valeurs, array $erreurs, int $statut): Response
    {
        $entretiens = $r->estEquipement() ? array_map(static fn (array $m): array => ['valeur' => (string) $m['id'], 'libelle' => (string) $m['operation']], $this->entretiens->liste($r->id)) : [];

        return $this->vues->reponse('@maison_patrimoine/interventions/formulaire.html.twig', [
            'r' => $r,
            'i' => $i,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'finances' => $this->finances($requete),
            'entretiens' => $entretiens,
            'tiers' => $this->tiers->choix(null === $i || null === $i['tiers_id'] ? null : (int) $i['tiers_id']),
            'photos' => null === $i ? [] : $this->gestion->photos((int) $i['id']),
            'photos_max' => GestionInterventions::PHOTOS_MAX,
            'par_envoi' => GestionPhotos::PAR_ENVOI,
            'taille_max_mo' => $this->photos->tailleMaximumMo(),
            'aujourdhui' => Saisie::aujourdhui()->format('Y-m-d'),
        ], $requete, $statut);
    }
}
