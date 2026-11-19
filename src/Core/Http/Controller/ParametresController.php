<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Securite\DureeSession;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use Psr\Log\LoggerInterface;

/** Paramètres du portail (phase 3 : nom de l'association et durée des sessions). */
final class ParametresController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ParametreDepot $parametres,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function formulaire(Request $requete): Response
    {
        return $this->afficher($requete, [
            'association' => (string) $this->parametres->lire('association.nom', ''),
            'session_duree' => (string) $this->parametres->lire('session.duree', DureeSession::Illimitee->value),
        ], []);
    }

    public function enregistrer(Request $requete): Response
    {
        $association = \is_string($requete->post('association')) ? trim($requete->post('association')) : '';
        $duree = DureeSession::tryFrom(\is_string($requete->post('session_duree')) ? $requete->post('session_duree') : '');
        $erreurs = [];
        if ('' === $association || mb_strlen($association) > 150) {
            $erreurs['association'] = 'core.parametres.erreurs.association';
        }
        if (null === $duree) {
            $erreurs['session_duree'] = 'core.parametres.erreurs.duree';
        }
        if ([] !== $erreurs || null === $duree) {
            return $this->afficher($requete, ['association' => $association, 'session_duree' => (string) $requete->post('session_duree')], $erreurs, 422);
        }

        $auteur = $this->utilisateur($requete);
        $this->parametres->ecrire('association.nom', $association, $auteur->id);
        $this->parametres->ecrire('session.duree', $duree->value, $auteur->id);
        $this->logger->info('Paramètres modifiés par {auteur} (durée de session : {duree}).', ['auteur' => $auteur->identifiant, 'duree' => $duree->value]);

        return $this->rediriger($requete, '/admin/parametres', 'core.parametres.enregistres');
    }

    /**
     * @param array<string, string> $valeurs
     * @param array<string, string> $erreurs
     */
    private function afficher(Request $requete, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        return $this->vues->reponse('admin/parametres.html.twig', [
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'durees' => DureeSession::cases(),
        ], $requete, $statut);
    }
}
