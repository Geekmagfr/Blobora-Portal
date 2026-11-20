<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\ActionConfie;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Service\GestionConfies;

/**
 * Actions rapides d'un objet confié, depuis sa fiche (SPECIFICATION.md §4.3) :
 * avancement, restitution, nouveau dépôt, don. En cas de refus, la fiche est
 * réaffichée avec le message (409 si elle a changé entre-temps ou si l'action
 * n'est plus possible, 422 pour une saisie invalide).
 */
final class ConfiesController extends ControleurAbstrait
{
    public function __construct(
        private readonly ObjetsController $objets,
        private readonly GestionConfies $gestion,
    ) {
    }

    public function avancer(Request $requete, string $code, string $action): Response
    {
        $objet = $this->objets->trouver($code);
        $etape = ActionConfie::tryFrom($action) ?? throw HttpException::introuvable();
        try {
            $erreurs = $this->gestion->avancer($objet, $etape, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->refus($requete, $objet, $e);
        }
        if ([] !== $erreurs) {
            return $this->objets->afficherFiche($requete, $objet, $erreurs, 422);
        }

        return $this->rediriger($requete, '/objets/'.$objet->code.'#confie', 'stock.confies.messages.'.str_replace('-', '_', $action));
    }

    public function proposerDon(Request $requete, string $code): Response
    {
        return $this->don($requete, $code, 'propose', fn (Objet $o) => $this->gestion->proposerDon($o, true, $requete->toutPost(), $this->utilisateur($requete)));
    }

    public function retirerProposition(Request $requete, string $code): Response
    {
        return $this->don($requete, $code, 'proposition_retiree', fn (Objet $o) => $this->gestion->proposerDon($o, false, $requete->toutPost(), $this->utilisateur($requete)));
    }

    public function accepterDon(Request $requete, string $code): Response
    {
        return $this->don($requete, $code, 'accepte', fn (Objet $o) => $this->gestion->accepterDon($o, $requete->toutPost(), $this->utilisateur($requete)));
    }

    public function refuserDon(Request $requete, string $code): Response
    {
        return $this->don($requete, $code, 'refuse', fn (Objet $o) => $this->gestion->refuserDon($o, $requete->toutPost(), $this->utilisateur($requete)));
    }

    /** @param \Closure(Objet): void $operation */
    private function don(Request $requete, string $code, string $message, \Closure $operation): Response
    {
        $objet = $this->objets->trouver($code);
        try {
            $operation($objet);
        } catch (OperationRefusee $e) {
            return $this->refus($requete, $objet, $e);
        }

        return $this->rediriger($requete, '/objets/'.$objet->code.'#confie', 'stock.confies.messages.don_'.$message);
    }

    private function refus(Request $requete, Objet $objet, OperationRefusee $e): Response
    {
        // Relire : la fiche affichée doit refléter l'état réel (et sa version) après le refus.
        return $this->objets->afficherFiche($requete, $this->objets->trouver($objet->code), ['general' => $e->cleMessage], 409);
    }
}
