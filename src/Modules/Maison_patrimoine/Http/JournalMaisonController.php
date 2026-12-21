<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\Televersements;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\JournalMaisonDepot;
use Blobora\Modules\Maison_patrimoine\Permissions;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionJournalMaison;
use Blobora\Modules\Maison_patrimoine\Service\GestionPhotos;

/**
 * Journal de la maison (SPECIFICATION §7) : lecture avec `consulter`, écriture avec `creer`.
 * Seul l'auteur modifie une entrée et ses photos ; l'auteur ou un compte qui a `gerer` la met à
 * la corbeille (vérifié par GestionJournalMaison, côté serveur).
 */
final class JournalMaisonController extends ControleurMaison
{
    private const URL = '/maison-patrimoine/journal';

    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly Kernel $kernel,
        private readonly Traducteur $traducteur,
        private readonly JournalMaisonDepot $entrees,
        private readonly GestionJournalMaison $gestion,
        private readonly Images $images,
        private readonly PhotoService $photos,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function liste(Request $requete): Response
    {
        return $this->afficherListe($requete, ['date_entree' => (new \DateTimeImmutable('today'))->format('Y-m-d')], [], 200);
    }

    public function creer(Request $requete): Response
    {
        [$code, $erreurs] = $this->gestion->creer($requete->toutPost(), $this->utilisateur($requete));
        if (null === $code) {
            return $this->afficherListe($requete, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::URL.'/'.$code.'/modifier#photos', 'maison_patrimoine.journal_maison.messages.cree');
    }

    public function edition(Request $requete, string $code): Response
    {
        $e = $this->trouverDeLAuteur($requete, $code);

        return $this->formulaire($requete, $e, array_map(static fn (mixed $v): string => (string) $v, $e), [], 200);
    }

    public function enregistrer(Request $requete, string $code): Response
    {
        $e = $this->trouverDeLAuteur($requete, $code);
        try {
            $erreurs = $this->gestion->modifier($e, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $e, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $e, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::URL.'#entree-'.$code, 'maison_patrimoine.journal_maison.messages.enregistree');
    }

    public function corbeille(Request $requete, string $code): Response
    {
        $e = $this->trouver($code);
        try {
            $this->gestion->mettreALaCorbeille($e, $this->utilisateur($requete), $this->policy->autorise($this->utilisateur($requete), Permissions::GERER));
        } catch (OperationRefusee) {
            throw HttpException::interdit();
        }

        return $this->rediriger($requete, self::URL, 'maison_patrimoine.journal_maison.messages.corbeille');
    }

    public function ajouterPhotos(Request $requete, string $code): Response
    {
        $e = $this->trouverDeLAuteur($requete, $code);
        $retour = self::URL.'/'.$code.'/modifier#photos';
        $fichiers = Televersements::choisis($requete->fichiers(), ['photos', 'photo'], GestionPhotos::PAR_ENVOI + 1);
        if ([] === $fichiers || \count($fichiers) > GestionPhotos::PAR_ENVOI) {
            return $this->formulaire($requete, $e, array_map(static fn (mixed $v): string => (string) $v, $e), ['photos' => 'maison_patrimoine.photos.erreurs.'.([] === $fichiers ? 'aucune' : 'trop')], 422);
        }
        try {
            [$nombre, $refus] = $this->gestion->ajouterPhotos($e, $fichiers, $this->utilisateur($requete), Environnement::Test !== $this->kernel->config()->environnement());
        } catch (OperationRefusee $ex) {
            return $this->rediriger($requete, $retour, $ex->cleMessage, 'erreur', $ex->parametres);
        }
        if (null !== $refus) {
            return $this->rediriger($requete, $retour, 'maison_patrimoine.photos.erreurs.refus', 'erreur', ['nombre' => $nombre, 'raison' => $this->traducteur->t($refus->cleMessage, $refus->parametres)]);
        }

        return $this->rediriger($requete, $retour, 'maison_patrimoine.photos.messages.ajoutees', 'succes', ['nombre' => $nombre]);
    }

    public function supprimerPhoto(Request $requete, string $code, string $photo): Response
    {
        $e = $this->trouverDeLAuteur($requete, $code);
        if (!$this->gestion->retirerPhoto($e, (int) $photo, $this->utilisateur($requete))) {
            throw HttpException::introuvable();
        }

        return $this->rediriger($requete, self::URL.'/'.$code.'/modifier#photos', 'maison_patrimoine.photos.messages.supprimee');
    }

    public function image(Request $requete, string $code, string $uuid): Response
    {
        return $this->images->servir($requete, $this->gestion->photos((int) $this->trouver($code)['id']), $uuid, false);
    }

    public function miniature(Request $requete, string $code, string $uuid): Response
    {
        return $this->images->servir($requete, $this->gestion->photos((int) $this->trouver($code)['id']), $uuid, true);
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function afficherListe(Request $requete, array $valeurs, array $erreurs, int $statut): Response
    {
        $u = $this->utilisateur($requete);
        $nombre = $this->entrees->nombre();
        $pages = max(1, (int) ceil($nombre / GestionJournalMaison::PAR_PAGE));
        $page = min($pages, max(1, (int) ($requete->query('page') ?? 1)));

        return $this->vues->reponse('@maison_patrimoine/journal/liste.html.twig', [
            'entrees' => array_map(static fn (array $e): array => $e + ['mienne' => GestionJournalMaison::estAuteur($e, $u)], $this->gestion->page($page)),
            'page' => $page,
            'pages' => $pages,
            'peut_creer' => $this->policy->autorise($u, Permissions::CREER),
            'gestionnaire' => $this->policy->autorise($u, Permissions::GERER),
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
        ], $requete, $statut);
    }

    /**
     * @param array<string, mixed> $e
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, array $e, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/journal/formulaire.html.twig', [
            'e' => $e,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'photos' => $this->gestion->photos((int) $e['id']),
            'photos_max' => GestionJournalMaison::PHOTOS_MAX,
            'par_envoi' => GestionPhotos::PAR_ENVOI,
            'taille_max_mo' => $this->photos->tailleMaximumMo(),
        ], $requete, $statut);
    }

    /** @return array<string, mixed> */
    private function trouver(string $code): array
    {
        return $this->entrees->parCode($code) ?? throw HttpException::introuvable();
    }

    /** @return array<string, mixed> l'entrée, si le compte connecté en est l'auteur ; sinon 403 */
    private function trouverDeLAuteur(Request $requete, string $code): array
    {
        $e = $this->trouver($code);

        return GestionJournalMaison::estAuteur($e, $this->utilisateur($requete)) ? $e : throw HttpException::interdit();
    }
}
