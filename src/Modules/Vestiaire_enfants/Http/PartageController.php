<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\AdresseAbsolue;
use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\ConsultationPublique;
use Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\RegroupementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;
use Blobora\Modules\Vestiaire_enfants\Permissions;
use Blobora\Modules\Vestiaire_enfants\Service\CataloguePublic;

/**
 * Partage (SPECIFICATION §4.6) : liens courts `/v`, `/e`, `/l` (ceux des QR codes) et
 * étiquettes imprimables. Un lien court mène à la fiche pour un compte connecté, à
 * la fiche publique si la garde-robe est publiée, sinon à la connexion.
 */
final class PartageController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly VetementDepot $vetements,
        private readonly RegroupementDepot $regroupements,
        private readonly CataloguePublic $catalogue,
        private readonly ConsultationPublique $consultation,
        private readonly AdresseAbsolue $adresse,
        private readonly Policy $policy,
    ) {
    }

    public function courtVetement(Request $requete, string $code): Response
    {
        $v = $this->vetements->parCode($code) ?? throw HttpException::introuvable();

        return $this->orienter($requete, '/vestiaire-enfants/vetements/'.$v['code'], 'actif' === $v['statut'] && $this->catalogue->publie('vetements') ? '/public/vestiaire-enfants/vetements/'.$v['code'] : null);
    }

    public function courtEnsemble(Request $requete, string $code): Response
    {
        return $this->courtRegroupement($requete, $code, TypeRegroupement::Ensemble);
    }

    public function courtLot(Request $requete, string $code): Response
    {
        return $this->courtRegroupement($requete, $code, TypeRegroupement::Lot);
    }

    public function etiquetteVetement(Request $requete, string $code): Response
    {
        $v = $this->vetements->parCode($code) ?? throw HttpException::introuvable();

        return $this->vues->reponse('@vestiaire_enfants/partage/etiquette.html.twig', [
            'titre' => VetementDepot::titre($v),
            'detail' => trim(((string) $v['enfant_prenom']).(null !== $v['taille'] ? ' · '.$v['taille'] : '')),
            'lien' => $this->adresse->pour($requete, '/ve/v/'.$v['code']),
            'retour' => '/vestiaire-enfants/vetements/'.$v['code'],
        ], $requete);
    }

    public function etiquetteRegroupement(Request $requete, string $code): Response
    {
        $type = str_starts_with($requete->chemin(), '/vestiaire-enfants/lots') ? TypeRegroupement::Lot : TypeRegroupement::Ensemble;
        $g = $this->regroupements->parCode($code, $type) ?? throw HttpException::introuvable();

        return $this->vues->reponse('@vestiaire_enfants/partage/etiquette.html.twig', [
            'titre' => (string) $g['nom'],
            'detail' => null,
            'lien' => $this->adresse->pour($requete, $type->court().'/'.$g['code']),
            'retour' => $type->chemin().'/'.$g['code'],
        ], $requete);
    }

    private function courtRegroupement(Request $requete, string $code, TypeRegroupement $type): Response
    {
        $g = $this->regroupements->parCode($code, $type) ?? throw HttpException::introuvable();
        $public = 'actif' === $g['statut'] && $this->catalogue->publie($type->value.'s') ? '/public/vestiaire-enfants/'.$type->value.'s/'.$g['code'] : null;

        return $this->orienter($requete, $type->chemin().'/'.$g['code'], $public);
    }

    private function orienter(Request $requete, string $fiche, ?string $public): Response
    {
        $utilisateur = $this->contexte($requete)->utilisateur();
        if (null !== $utilisateur && $this->policy->autorise($utilisateur, Permissions::CONSULTER)) {
            return Response::redirection($fiche, 302);
        }
        if (null !== $public && $this->consultation->actif()) {
            return Response::redirection($public, 302);
        }

        return Response::redirection('/connexion?retour='.rawurlencode($fiche), 302)->avecEntete('Cache-Control', 'no-store');
    }
}
