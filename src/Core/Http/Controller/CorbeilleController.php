<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\GestionCorbeille;
use PortailAsso\Core\Service\OperationRefusee;

/**
 * Corbeille (SPECIFICATION.md §19) : fiches supprimées de tous les modules,
 * restauration et suppression définitive confirmée. Permission
 * core.corbeille.gerer (gestionnaire), vérifiée par le noyau.
 */
final class CorbeilleController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly GestionCorbeille $corbeille,
        private readonly ParametreDepot $parametres,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $groupes = [];
        foreach ($this->corbeille->groupes() as $groupe) {
            $elements = [];
            foreach ($groupe['elements'] as $element) {
                $elements[] = ['element' => $element, 'purge_le' => $this->corbeille->purgeLe($element)];
            }
            $groupes[] = ['corbeille' => $groupe['corbeille'], 'elements' => $elements];
        }

        return $this->vues->reponse('corbeille/liste.html.twig', [
            'groupes' => $groupes,
            'retention' => GestionCorbeille::retention($this->parametres),
        ], $requete);
    }

    public function restaurer(Request $requete, string $type, string $id): Response
    {
        try {
            $this->corbeille->restaurer($type, (int) $id, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/corbeille', $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/corbeille', 'core.corbeille.messages.restauree');
    }

    public function supprimer(Request $requete, string $type, string $id): Response
    {
        try {
            $this->corbeille->supprimerDefinitivement($type, (int) $id, '1' === $requete->post('confirmer'), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/corbeille', $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/corbeille', 'core.corbeille.messages.supprimee');
    }
}
