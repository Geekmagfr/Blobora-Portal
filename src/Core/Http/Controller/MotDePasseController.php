<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\Authentification;

/** Changement de son propre mot de passe ; imposé après un mot de passe provisoire. */
final class MotDePasseController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly Authentification $authentification,
    ) {
    }

    public function formulaire(Request $requete): Response
    {
        return $this->afficher($requete, []);
    }

    public function changer(Request $requete): Response
    {
        $utilisateur = $this->utilisateur($requete);
        $session = $this->contexte($requete)->session();
        $champ = static fn (string $cle): string => \is_string($requete->post($cle)) ? $requete->post($cle) : '';

        $erreurs = $this->authentification->changerMotDePasse($utilisateur, $champ('actuel'), $champ('nouveau'), $champ('confirmation'), $session->id ?? 0);
        if ([] !== $erreurs) {
            return $this->afficher($requete, $erreurs, 422);
        }

        return $this->rediriger($requete, '/', 'core.mot_de_passe.change');
    }

    /** @param array<string, string> $erreurs */
    private function afficher(Request $requete, array $erreurs, int $statut = 200): Response
    {
        return $this->vues->reponse('compte/mot_de_passe.html.twig', [
            'impose' => $this->utilisateur($requete)->doitChangerMotDePasse,
            'erreurs' => $erreurs,
            'minimum' => Authentification::MOT_DE_PASSE_MINIMUM,
        ], $requete, $statut);
    }
}
