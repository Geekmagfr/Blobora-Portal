<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\GestionDemo;
use PortailAsso\Core\Service\OperationRefusee;

/**
 * Page « Démonstration » (/admin/demo, administrateur) : charger le jeu de démo
 * sur une base sans donnée réelle, ou le supprimer (SPECIFICATION.md §22.5).
 */
final class DemoController extends ControleurAbstrait
{
    public function __construct(private readonly Vues $vues, private readonly GestionDemo $demo)
    {
    }

    public function page(Request $requete): Response
    {
        return $this->afficher($requete, [], null, 200);
    }

    public function charger(Request $requete): Response
    {
        try {
            $comptes = $this->demo->charger($this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, [], $e->cleMessage, 409);
        }

        // Les mots de passe ne sont montrés qu'ici, une seule fois : page jamais mise en cache.
        return $this->afficher($requete, $comptes, null, 200)->avecEntete('Cache-Control', 'no-store');
    }

    public function supprimer(Request $requete): Response
    {
        $auteur = $this->utilisateur($requete);
        if ($auteur->estDemo) {
            return $this->afficher($requete, [], 'core.demo.erreurs.compte_demo', 403);
        }
        if ('1' !== $requete->post('confirmer')) {
            return $this->afficher($requete, [], 'core.demo.erreurs.confirmer', 422);
        }
        try {
            $this->demo->supprimer($auteur);
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, [], $e->cleMessage, 409);
        }

        return $this->rediriger($requete, '/admin/demo', 'core.demo.supprimee');
    }

    /** @param list<array{identifiant: string, mot_de_passe: string, role: string}> $comptes */
    private function afficher(Request $requete, array $comptes, ?string $erreur, int $statut): Response
    {
        $actif = $this->demo->actif();

        return $this->vues->reponse('admin/demo.html.twig', [
            'actif' => $actif,
            'disponible' => $this->demo->disponible(),
            'reelles' => $actif ? [] : $this->demo->donneesReelles(),
            'liens' => $actif ? $this->demo->liens() : [],
            'comptes' => $comptes,
            'erreur' => $erreur,
            'compte_demo' => $this->utilisateur($requete)->estDemo,
        ], $requete, $statut);
    }
}
