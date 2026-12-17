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
use Blobora\Core\Service\FichierService;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Maison_patrimoine\Domain\Moment;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\JalonDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PhotoChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PieceDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionChantiers;
use Blobora\Modules\Maison_patrimoine\Service\GestionPhotos;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;

/** Photos d'un chantier (SPECIFICATION §4.5.1), images comprises : servies seulement avec `consulter`. */
final class PhotosController extends ControleurMaison
{
    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly PhotoChantierDepot $photos,
        private readonly GestionPhotos $gestion,
        private readonly PieceDepot $pieces,
        private readonly JalonDepot $jalons,
        private readonly PhotoService $service,
        private readonly FichierService $fichiers,
        private readonly Kernel $kernel,
        private readonly Traducteur $traducteur,
    ) {
        parent::__construct($policy, $chantiers);
    }

    /** Action rapide « Ajouter des photos » : choix du chantier. */
    public function choisir(Request $requete): Response
    {
        return $this->vues->reponse('@maison_patrimoine/photos/choisir.html.twig', ['chantiers' => $this->chantiers->tous()], $requete);
    }

    public function nouvelles(Request $requete, string $code): Response
    {
        $c = $this->chantier($code);
        $valeurs = ['moment' => Moment::Pendant->value, 'prise_le' => Saisie::aujourdhui()->format('Y-m-d')];

        return $this->formulaire($requete, $c, null, $valeurs, [], 200);
    }

    public function ajouter(Request $requete, string $code): Response
    {
        $c = $this->chantier($code);
        $fichiers = Televersements::choisis($requete->fichiers(), ['photos', 'photo'], GestionPhotos::PAR_ENVOI + 1);
        $erreurs = match (true) {
            [] === $fichiers => ['photos' => 'maison_patrimoine.photos.erreurs.aucune'],
            \count($fichiers) > GestionPhotos::PAR_ENVOI => ['photos' => 'maison_patrimoine.photos.erreurs.trop'],
            default => [],
        };
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, null, self::saisie($requete), $erreurs, 422);
        }
        $retour = self::adresse($code, '#photos');
        try {
            [$nombre, $erreurs, $refus] = $this->gestion->ajouter($c, $fichiers, $requete->toutPost(), $this->utilisateur($requete), Environnement::Test !== $this->kernel->config()->environnement());
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, $retour, $e->cleMessage, 'erreur', $e->parametres);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, null, self::saisie($requete), $erreurs, 422);
        }
        if (null !== $refus) {
            return $this->rediriger($requete, $retour, 'maison_patrimoine.photos.erreurs.refus', 'erreur', ['nombre' => $nombre, 'raison' => $this->traducteur->t($refus->cleMessage, $refus->parametres)]);
        }

        return $this->rediriger($requete, $retour, 'maison_patrimoine.photos.messages.ajoutees', 'succes', ['nombre' => $nombre]);
    }

    public function edition(Request $requete, string $code, string $id): Response
    {
        [$c, $p] = $this->trouver($code, $id);

        return $this->formulaire($requete, $c, $p, array_map(static fn (mixed $v): string => (string) $v, $p), [], 200);
    }

    public function enregistrer(Request $requete, string $code, string $id): Response
    {
        [$c, $p] = $this->trouver($code, $id);
        try {
            $erreurs = $this->gestion->modifier($c, $p, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $c, $p, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, $p, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::adresse($code, '#photos'), 'maison_patrimoine.photos.messages.enregistree');
    }

    public function principale(Request $requete, string $code, string $id): Response
    {
        [$c, $p] = $this->trouver($code, $id);
        $this->gestion->definirPrincipale($c, $p, $this->utilisateur($requete));

        return $this->rediriger($requete, self::adresse($code, '#photos'), 'maison_patrimoine.photos.messages.principale');
    }

    public function supprimer(Request $requete, string $code, string $id): Response
    {
        [$c, $p] = $this->trouver($code, $id);
        if (!$this->gestion->supprimer($c, $p, '1' === $requete->post('confirmer'), $this->utilisateur($requete))) {
            return $this->vues->reponse('@maison_patrimoine/photos/confirmer.html.twig', ['c' => $c, 'p' => $p + ['uuid' => $this->uuid($p)]], $requete, 422);
        }

        return $this->rediriger($requete, self::adresse($code, '#photos'), 'maison_patrimoine.photos.messages.supprimee');
    }

    public function image(Request $requete, string $code, string $uuid): Response
    {
        return $this->servir($requete, $code, $uuid, false);
    }

    public function miniature(Request $requete, string $code, string $uuid): Response
    {
        return $this->servir($requete, $code, $uuid, true);
    }

    /** L'image n'est servie que si elle est rattachée à ce chantier, hors corbeille (SPECIFICATION §15). */
    private function servir(Request $requete, string $code, string $uuid, bool $miniature): Response
    {
        $c = $this->chantier($code);
        $fichier = $this->fichiers->parUuid($uuid);
        $rattachee = [] !== array_filter($this->service->photos(GestionChantiers::TYPE, (int) $c['id']), static fn ($p): bool => $p->uuid === $uuid);
        if (null === $fichier || !$rattachee) {
            throw HttpException::introuvable();
        }
        $etag = '"'.substr($fichier->sha256, 0, 32).($miniature ? '-m' : '').'"';
        // Revalidée à chaque affichage : une photo retirée ou un droit perdu s'applique aussitôt.
        $cache = 'private, no-cache';
        if ($requete->entete('if-none-match') === $etag) {
            return (new Response('', 304))->avecEntete('ETag', $etag)->avecEntete('Cache-Control', $cache);
        }
        $contenu = @file_get_contents($this->fichiers->cheminAbsolu($fichier, $miniature));
        if (false === $contenu) {
            throw HttpException::introuvable();
        }

        return (new Response($contenu, 200))
            ->avecEntete('Content-Type', $fichier->typeMime)
            ->avecEntete('Content-Length', (string) \strlen($contenu))
            ->avecEntete('Content-Disposition', 'inline')
            ->avecEntete('Cache-Control', $cache)
            ->avecEntete('ETag', $etag);
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function trouver(string $code, string $id): array
    {
        $c = $this->chantier($code);

        return [$c, $this->photos->parId((int) $id, (int) $c['id']) ?? throw HttpException::introuvable()];
    }

    /** @param array<string, mixed> $p */
    private function uuid(array $p): string
    {
        return $this->service->photo((int) $p['photo_id'])->uuid ?? throw HttpException::introuvable();
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed>|null $p photo modifiée ; null pour un envoi
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, array $c, ?array $p, array $valeurs, array $erreurs, int $statut): Response
    {
        $pieces = array_map(static fn (array $x): array => ['valeur' => (string) $x['id'], 'libelle' => $x['nom']], $this->pieces->toutes());
        if (null !== $p && null !== $p['piece_id'] && !\in_array((string) $p['piece_id'], array_column($pieces, 'valeur'), true)) {
            $pieces[] = ['valeur' => (string) $p['piece_id'], 'libelle' => (string) $p['piece']];
        }

        return $this->vues->reponse('@maison_patrimoine/photos/formulaire.html.twig', [
            'c' => $c,
            'p' => null === $p ? null : $p + ['uuid' => $this->uuid($p)],
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'pieces' => $pieces,
            'jalons' => array_map(static fn (array $j): array => ['valeur' => (string) $j['id'], 'libelle' => (string) $j['libelle']], $this->jalons->duChantier((int) $c['id'])),
            'moments' => array_column(Moment::cases(), 'value'),
            'par_envoi' => GestionPhotos::PAR_ENVOI,
            'par_chantier' => GestionPhotos::PAR_CHANTIER,
            'taille_max_mo' => $this->service->tailleMaximumMo(),
            'aujourdhui' => Saisie::aujourdhui()->format('Y-m-d'),
        ], $requete, $statut);
    }
}
