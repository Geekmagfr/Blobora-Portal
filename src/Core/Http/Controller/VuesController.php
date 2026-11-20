<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Service\GestionVues;
use PortailAsso\Core\Service\OperationRefusee;

/** Enregistrer et retirer une vue de liste (tout utilisateur connecté, core.compte.personnel). */
final class VuesController extends ControleurAbstrait
{
    public function __construct(private readonly GestionVues $gestion)
    {
    }

    public function enregistrer(Request $requete): Response
    {
        $erreurs = $this->gestion->enregistrer($requete->toutPost(), $this->utilisateur($requete));
        $retour = self::retour($requete);
        if ([] !== $erreurs) {
            return $this->rediriger($requete, $retour, (string) reset($erreurs), 'erreur');
        }

        return $this->rediriger($requete, $retour, 'core.vues.messages.enregistree');
    }

    public function supprimer(Request $requete, string $id): Response
    {
        try {
            $this->gestion->supprimer((int) $id, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::retour($requete), $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, self::retour($requete), 'core.vues.messages.supprimee');
    }

    /** Retour vers la liste : chemin local seulement (pas de redirection ouverte). */
    private static function retour(Request $requete): string
    {
        return self::retourSur($requete->post('retour'));
    }
}
