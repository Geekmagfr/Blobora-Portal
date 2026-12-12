<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Http;

use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Famille\Infrastructure\EnfantDepot;
use Blobora\Modules\Famille\Service\GestionEnfants;

/**
 * Administration → Famille (modules/famille/SPECIFICATION.md §4.2) : tous les
 * enfants et le compte que chacun utilise lui-même.
 */
final class AdminController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly EnfantDepot $enfants,
        private readonly GestionEnfants $gestion,
        private readonly UtilisateurDepot $utilisateurs,
    ) {
    }

    public function page(Request $requete): Response
    {
        $noms = [];
        $proposes = [];
        foreach ($this->utilisateurs->tous() as $u) {
            $noms[$u->id] = $u->nomAffiche;
            if ($u->actif && !$u->estAnonymise()) {
                $proposes[$u->id] = $u->nomAffiche.' ('.$u->identifiant.')';
            }
        }

        return $this->vues->reponse('@famille/admin/page.html.twig', [
            'enfants' => $this->enfants->tous(),
            'noms' => $noms,
            'proposes' => $proposes,
        ], $requete);
    }

    public function compte(Request $requete, string $id): Response
    {
        $e = $this->enfants->parId((int) $id) ?? throw HttpException::introuvable();
        $compte = $requete->post('compte');
        $version = $requete->post('version');
        try {
            $this->gestion->definirCompte($e['id'], \is_string($version) && ctype_digit($version) ? (int) $version : 0,
                \is_string($compte) && ctype_digit($compte) && '0' !== $compte ? (int) $compte : null, $this->utilisateur($requete));
        } catch (OperationRefusee $x) {
            return $this->rediriger($requete, '/admin/famille', $x->cleMessage, 'erreur', $x->parametres);
        }

        return $this->rediriger($requete, '/admin/famille', 'famille.admin.messages.compte', 'succes', ['prenom' => $e['prenom']]);
    }
}
