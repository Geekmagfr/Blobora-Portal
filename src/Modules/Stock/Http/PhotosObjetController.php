<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Domain\Fichier\FichierRefuse;
use PortailAsso\Core\Domain\Fichier\Photo;
use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Http\Televersements;
use PortailAsso\Core\Kernel\Environnement;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Service\PhotoService;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Permissions;
use PortailAsso\Modules\Stock\Service\GestionObjets;

/** Photos d'un objet (permission stock.photo.gerer), via le service des photos du noyau. */
final class PhotosObjetController extends ControleurAbstrait
{
    public function __construct(
        private readonly ObjetDepot $objets,
        private readonly PhotoService $photos,
        private readonly Kernel $kernel,
        private readonly Policy $policy,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function ajouter(Request $requete, string $code): Response
    {
        $objet = $this->trouver($code, $requete);
        // `photos[]` : plusieurs photos d'un coup (phase 29) ; `photo` : un seul fichier.
        $fichiers = Televersements::choisis($requete->fichiers(), ['photos', 'photo'], ObjetsController::PHOTOS_MAX);
        $ajoutees = 0;
        try {
            foreach ([] === $fichiers ? [[]] : $fichiers as $fichier) {
                // Origine (is_uploaded_file) toujours vérifiée, sauf en environnement de test.
                $this->photos->ajouter(GestionObjets::TYPE, $objet->id, $objet->code, $fichier, $this->utilisateur($requete), Environnement::Test !== $this->kernel->config()->environnement());
                ++$ajoutees;
            }
        } catch (FichierRefuse $e) {
            if ($ajoutees > 0) {
                return $this->rediriger($requete, '/objets/'.$objet->code.'#photos', 'stock.photos.messages.ajoutees_puis_refus', 'erreur',
                    ['nombre' => $ajoutees, 'raison' => $this->traducteur->t($e->cleMessage, $e->parametres)]);
            }

            return $this->rediriger($requete, '/objets/'.$objet->code.'#photos', $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/objets/'.$objet->code.'#photos', $ajoutees > 1 ? 'stock.photos.messages.ajoutees' : 'stock.photos.messages.ajoutee', 'succes', ['nombre' => $ajoutees]);
    }

    public function principale(Request $requete, string $code, string $photo): Response
    {
        [$objet, $cible] = $this->trouverPhoto($code, $photo, $requete);
        $this->photos->definirPrincipale($cible, $objet->code, $this->utilisateur($requete));

        return $this->rediriger($requete, '/objets/'.$objet->code.'#photos', 'stock.photos.messages.principale');
    }

    public function monter(Request $requete, string $code, string $photo): Response
    {
        [$objet, $cible] = $this->trouverPhoto($code, $photo, $requete);
        $this->photos->deplacer($cible, -1, $objet->code, $this->utilisateur($requete));

        return $this->rediriger($requete, '/objets/'.$objet->code.'#photo-'.$cible->id);
    }

    public function descendre(Request $requete, string $code, string $photo): Response
    {
        [$objet, $cible] = $this->trouverPhoto($code, $photo, $requete);
        $this->photos->deplacer($cible, 1, $objet->code, $this->utilisateur($requete));

        return $this->rediriger($requete, '/objets/'.$objet->code.'#photo-'.$cible->id);
    }

    public function supprimer(Request $requete, string $code, string $photo): Response
    {
        [$objet, $cible] = $this->trouverPhoto($code, $photo, $requete);
        $this->photos->retirer($cible, $objet->code, $this->utilisateur($requete));

        return $this->rediriger($requete, '/objets/'.$objet->code.'#photos', 'stock.photos.messages.supprimee');
    }

    private function trouver(string $code, Request $requete): Objet
    {
        $objet = $this->objets->parCode(strtoupper($code));
        if (null === $objet || $objet->supprime) {
            throw HttpException::introuvable();
        }
        // Fiche archivée : seul un gestionnaire la modifie, photos comprises (SPECIFICATION.md §19).
        if ($objet->estArchive() && !$this->policy->autorise($this->utilisateur($requete), Permissions::SORTIE_GERER)) {
            throw HttpException::interdit();
        }

        return $objet;
    }

    /** @return array{0: Objet, 1: Photo} */
    private function trouverPhoto(string $code, string $id, Request $requete): array
    {
        $objet = $this->trouver($code, $requete);
        $photo = $this->photos->photo((int) $id);
        if (null === $photo || GestionObjets::TYPE !== $photo->entiteType || $photo->entiteId !== $objet->id) {
            throw HttpException::introuvable();
        }

        return [$objet, $photo];
    }
}
