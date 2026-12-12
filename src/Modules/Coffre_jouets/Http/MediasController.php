<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Http;

use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Domain\Fichier\Photo;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\Televersements;
use Blobora\Core\Kernel\Environnement;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Service\GestionJouets;

/**
 * Médias d'un jouet (SPECIFICATION §4.3) : photos (une principale), visuels de référence
 * et images de notice, par le service des photos du noyau (type vérifié par le contenu,
 * ré-encodage, métadonnées retirées). Un jouet sorti ne se modifie plus.
 */
final class MediasController extends ControleurCoffre
{
    public function __construct(
        Policy $policy,
        PhotoService $photos,
        JouetDepot $jouets,
        private readonly GestionJouets $gestion,
        private readonly Kernel $kernel,
        private readonly Traducteur $traducteur,
    ) {
        parent::__construct($policy, $photos, $jouets);
    }

    public function ajouter(Request $requete, string $code): Response
    {
        $j = $this->modifiable($code);
        $nature = $requete->post('nature');
        $nature = \is_string($nature) && isset(GestionJouets::NATURES[$nature]) ? $nature : 'photo';
        $fichiers = Televersements::choisis($requete->fichiers(), ['medias', 'media'], GestionJouets::MEDIAS_MAX);
        $retour = '/coffre-jouets/jouets/'.$code.'#medias-'.$nature;
        if ([] === $fichiers) {
            return $this->rediriger($requete, $retour, 'coffre_jouets.medias.erreurs.aucun', 'erreur');
        }
        try {
            $nombre = $this->gestion->ajouterMedias($j, $nature, $fichiers, $this->utilisateur($requete), Environnement::Test !== $this->kernel->config()->environnement());
        } catch (FichierRefuse $e) {
            return $this->rediriger($requete, $retour, 'coffre_jouets.medias.erreurs.refus', 'erreur', ['raison' => $this->traducteur->t($e->cleMessage, $e->parametres)]);
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, $retour, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, $retour, 'coffre_jouets.medias.messages.ajoutes', 'succes', ['nombre' => $nombre]);
    }

    public function principale(Request $requete, string $code, string $media): Response
    {
        [$j, $photo] = $this->media($code, $media);
        if (GestionJouets::TYPE !== $photo->entiteType) {
            throw HttpException::introuvable();
        }
        $this->photos->definirPrincipale($photo, (string) $j['code'], $this->utilisateur($requete));

        return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code.'#medias-photo', 'coffre_jouets.medias.messages.principale');
    }

    public function monter(Request $requete, string $code, string $media): Response
    {
        return $this->deplacer($requete, $code, $media, -1);
    }

    public function descendre(Request $requete, string $code, string $media): Response
    {
        return $this->deplacer($requete, $code, $media, 1);
    }

    public function supprimer(Request $requete, string $code, string $media): Response
    {
        [$j, $photo] = $this->media($code, $media);
        $this->photos->retirer($photo, (string) $j['code'], $this->utilisateur($requete));
        $this->gestion->recalculer((int) $j['id']);

        return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code.'#medias-'.self::nature($photo), 'coffre_jouets.medias.messages.supprime');
    }

    private function deplacer(Request $requete, string $code, string $media, int $sens): Response
    {
        [$j, $photo] = $this->media($code, $media);
        $this->photos->deplacer($photo, $sens, (string) $j['code'], $this->utilisateur($requete));

        return $this->rediriger($requete, '/coffre-jouets/jouets/'.$code.'#medias-'.self::nature($photo));
    }

    /** @return array<string, mixed> */
    private function modifiable(string $code): array
    {
        $j = $this->trouver($code);
        if (null !== $j['sortie_type']) {
            throw HttpException::interdit();
        }

        return $j;
    }

    /** @return array{0: array<string, mixed>, 1: Photo} */
    private function media(string $code, string $id): array
    {
        $j = $this->modifiable($code);
        $photo = $this->photos->photo((int) $id);
        if (null === $photo || !\in_array($photo->entiteType, GestionJouets::NATURES, true) || $photo->entiteId !== (int) $j['id']) {
            throw HttpException::introuvable();
        }

        return [$j, $photo];
    }

    private static function nature(Photo $photo): string
    {
        return (string) array_search($photo->entiteType, GestionJouets::NATURES, true);
    }
}
