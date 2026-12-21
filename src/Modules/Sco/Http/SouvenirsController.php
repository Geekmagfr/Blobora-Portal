<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Http;

use Blobora\Core\Http\Televersements;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\FichierService;
use Blobora\Modules\Sco\Infrastructure\AnneeDepot;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Service\ConflitDeVersion;
use Blobora\Modules\Sco\Service\EnfantsSco;
use Blobora\Modules\Sco\Service\GestionSorties;
use Blobora\Modules\Sco\Service\GestionSouvenirs;
use Blobora\Modules\Sco\Service\Saisie;

/**
 * Souvenirs de sorties et carnet de l'année (SPECIFICATION §10). Les photos ne sont servies qu'ici,
 * pour un compte qui voit l'enfant de la sortie, jamais en cache partagé (SCO-09.1).
 */
final class SouvenirsController extends ControleurSco
{
    public function __construct(
        Vues $vues,
        EnfantsSco $enfants,
        InscriptionDepot $inscriptions,
        private readonly GestionSorties $sorties,
        private readonly GestionSouvenirs $souvenirs,
        private readonly AnneeDepot $annees,
        private readonly FichierService $fichiers,
        private readonly Kernel $kernel,
    ) {
        parent::__construct($vues, $enfants, $inscriptions);
    }

    public function edition(Request $requete, string $code): Response
    {
        $s = $this->souvenir($requete, $code);

        return $this->formulaire($requete, $s, self::valeurs(array_intersect_key($s, array_flip(['recit', 'mots_enfants', 'version']))), [], 200);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $s = $this->souvenir($requete, $code);
        try {
            $erreurs = $this->souvenirs->enregistrer($s, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $s, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $s, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vie-scolaire/sorties/'.$code, 'sco.souvenirs.messages.enregistre');
    }

    public function ajouterPhotos(Request $requete, string $code): Response
    {
        $s = $this->souvenir($requete, $code);
        $choisis = Televersements::choisis($requete->fichiers(), ['photos'], GestionSouvenirs::MAX_PHOTOS);
        if ([] === $choisis) {
            return $this->rediriger($requete, '/vie-scolaire/sorties/'.$code.'/souvenir', 'sco.souvenirs.erreurs.aucune_photo', 'erreur');
        }
        [$ajoutees, $refus] = $this->souvenirs->ajouterPhotos($s, $choisis, $this->utilisateur($requete), Environnement::Test !== $this->kernel->config()->environnement());
        if (null !== $refus) {
            return $this->rediriger($requete, '/vie-scolaire/sorties/'.$code.'/souvenir', $refus->cleMessage, 'erreur', $refus->parametres + ['ajoutees' => $ajoutees]);
        }

        return $this->rediriger($requete, '/vie-scolaire/sorties/'.$code.'/souvenir', 'sco.souvenirs.messages.photos', 'succes', ['nombre' => $ajoutees]);
    }

    public function retirerPhoto(Request $requete, string $code, string $id): Response
    {
        $s = $this->souvenir($requete, $code);
        $photo = $this->souvenirs->photo($s, (int) $id) ?? throw HttpException::introuvable();
        $this->souvenirs->retirerPhoto($s, $photo, $this->utilisateur($requete));

        return $this->rediriger($requete, '/vie-scolaire/sorties/'.$code.'/souvenir', 'sco.souvenirs.messages.photo_retiree');
    }

    public function photo(Request $requete, string $code, string $id): Response
    {
        return $this->servir($requete, $code, (int) $id, false);
    }

    public function miniature(Request $requete, string $code, string $id): Response
    {
        return $this->servir($requete, $code, (int) $id, true);
    }

    /** Carnet de l'année : sorties passées, de la plus ancienne à la plus récente, filtrables par enfant. */
    public function carnet(Request $requete): Response
    {
        if (null !== ($invitation = $this->invitation($requete))) {
            return $invitation;
        }
        $compte = $this->utilisateur($requete);
        $annees = $this->annees->toutes();
        $choisie = (string) $requete->query('annee', '');
        $annee = null;
        foreach ($annees as $a) {
            if ((string) $a['id'] === $choisie) {
                $annee = $a;
            }
        }
        $annee ??= $this->annees->duJour(Saisie::aujourdhui()->format('Y-m-d')) ?? ($annees[0] ?? null);
        $enfants = $this->enfants->visibles($compte);
        $enfant = (string) $requete->query('enfant', '');
        $enfantId = ctype_digit($enfant) && isset($enfants[(int) $enfant]) ? (int) $enfant : null;

        return $this->vues->reponse('@sco/souvenirs/carnet.html.twig', ['annee' => $annee, 'annees' => $annees, 'enfants' => $enfants, 'enfant' => $enfantId,
            'carnet' => null === $annee ? [] : $this->souvenirs->carnet($compte, $annee, $enfantId)], $requete);
    }

    private function servir(Request $requete, string $code, int $id, bool $miniature): Response
    {
        // Même règle que la page : une sortie redevenue à venir (date modifiée) ne sert plus ses photos.
        $s = $this->souvenir($requete, $code);
        $photo = $this->souvenirs->photo($s, $id);
        $fichier = null === $photo ? null : $this->fichiers->parUuid($photo->uuid);
        $contenu = null === $fichier ? false : @file_get_contents($this->fichiers->cheminAbsolu($fichier, $miniature));
        if (null === $fichier || false === $contenu) {
            throw HttpException::introuvable();
        }

        return (new Response($contenu, 200))
            ->avecEntete('Content-Type', $fichier->typeMime)
            ->avecEntete('Content-Length', (string) \strlen($contenu))
            ->avecEntete('Cache-Control', 'private, no-store');
    }

    /** @return array<string, mixed> sortie visible dont la date est arrivée */
    private function souvenir(Request $requete, string $code): array
    {
        $s = $this->sorties->sortie($this->utilisateur($requete), $code) ?? throw HttpException::introuvable();

        return GestionSouvenirs::estSouvenir($s) ? $s : throw HttpException::introuvable();
    }

    /**
     * @param array<string, mixed> $s
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, array $s, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@sco/souvenirs/formulaire.html.twig', ['s' => $s, 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'photos' => $this->souvenirs->photos($s),
            'max_photos' => GestionSouvenirs::MAX_PHOTOS, 'taille_max' => $this->fichiers->tailleMaximumMo()], $requete, $statut);
    }
}
