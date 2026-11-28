<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Http;

use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Adherents\Infrastructure\TarifDepot;
use PortailAsso\Modules\Adherents\Service\ReglagesAdherents;
use PortailAsso\Modules\Caisse\Domain\Montant;

/** Administration → Adhérents : tarifs et seuil (§4.4). */
final class ReglagesAdherentsController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ReglagesAdherents $reglages,
        private readonly TarifDepot $tarifs,
    ) {
    }

    public function page(Request $requete): Response
    {
        return $this->afficher($requete, [], [], null);
    }

    public function seuil(Request $requete): Response
    {
        $erreurs = $this->reglages->enregistrerSeuil($requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->afficher($requete, ['seuil' => $erreurs], ['seuil' => $requete->toutPost()], null, 422);
        }

        return $this->rediriger($requete, '/admin/adherents', 'adherents.reglages.messages.seuil');
    }

    public function ajouter(Request $requete): Response
    {
        $erreurs = $this->reglages->ajouterTarif($requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->afficher($requete, ['nouveau' => $erreurs], ['nouveau' => $requete->toutPost()], null, 422);
        }

        return $this->rediriger($requete, '/admin/adherents#tarifs', 'adherents.reglages.messages.tarif_ajoute');
    }

    public function modifier(Request $requete, string $id): Response
    {
        $tarif = $this->tarifs->parId((int) $id);
        if (null === $tarif) {
            throw HttpException::introuvable();
        }
        try {
            $erreurs = $this->reglages->modifierTarif($tarif, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, [], [], $e->cleMessage, 409);
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, ['tarif_'.$tarif->id => $erreurs], ['tarif_'.$tarif->id => $requete->toutPost()], null, 422);
        }

        return $this->rediriger($requete, '/admin/adherents#tarifs', 'adherents.reglages.messages.tarif_modifie');
    }

    /**
     * @param array<string, array<string, string>> $erreurs
     * @param array<string, array<string, mixed>> $saisies
     */
    private function afficher(Request $requete, array $erreurs, array $saisies, ?string $general, int $statut = 200): Response
    {
        return $this->vues->reponse('@adherents/reglages.html.twig', [
            'tarifs' => array_map(static fn ($t): array => ['t' => $t, 'montant' => Montant::saisie($t->montantCentimes)], $this->tarifs->tous()),
            'seuil' => \is_string($saisies['seuil']['seuil'] ?? null) ? $saisies['seuil']['seuil'] : (string) $this->reglages->seuilJours(),
            'erreurs' => $erreurs,
            'saisies' => $saisies,
            'general' => $general,
        ], $requete, $statut);
    }
}
