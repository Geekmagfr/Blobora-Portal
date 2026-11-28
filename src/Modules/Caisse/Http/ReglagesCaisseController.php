<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Http;

use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Caisse\Domain\Caisse;
use PortailAsso\Modules\Caisse\Domain\Montant;
use PortailAsso\Modules\Caisse\Infrastructure\EnvoiDepot;
use PortailAsso\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;
use PortailAsso\Modules\Caisse\Paheko\PasserellePaheko;
use PortailAsso\Modules\Caisse\Service\ReglagesCaisse;

/** Administration → Caisse : caisses, natures et comptes, seuil de remise (§3, §7.3). */
final class ReglagesCaisseController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ReglagesCaisse $reglages,
        private readonly ReferentielsCaisseDepot $referentiels,
        private readonly PasserellePaheko $passerelle,
        private readonly EnvoiDepot $envois,
    ) {
    }

    public function paheko(Request $requete): Response
    {
        $erreurs = $this->passerelle->enregistrer($requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->afficher($requete, ['paheko' => $erreurs], ['paheko' => $requete->toutPost()], null, 422);
        }

        return $this->rediriger($requete, '/admin/caisse#paheko', 'caisse.paheko.messages.enregistre');
    }

    public function verifierPaheko(Request $requete): Response
    {
        return $this->afficher($requete, [], [], null, 200, $this->passerelle->verifier());
    }

    public function validerComptes(Request $requete): Response
    {
        $valides = '1' === $requete->post('valides');
        $this->passerelle->validerComptes($valides, $this->utilisateur($requete));

        return $this->rediriger($requete, '/admin/caisse#paheko', $valides ? 'caisse.paheko.messages.comptes_valides' : 'caisse.paheko.messages.comptes_invalides');
    }

    public function renvoyer(Request $requete, string $ecriture): Response
    {
        $ok = $this->passerelle->renvoyer($ecriture, $this->utilisateur($requete));

        return $this->rediriger($requete, '/admin/caisse#envois', $ok ? 'caisse.paheko.messages.renvoye' : 'caisse.paheko.messages.renvoi_impossible', $ok ? 'succes' : 'erreur');
    }

    public function page(Request $requete): Response
    {
        return $this->afficher($requete, [], [], null);
    }

    public function comptes(Request $requete): Response
    {
        $erreurs = $this->reglages->enregistrerComptes($requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->afficher($requete, ['comptes' => $erreurs], ['comptes' => $requete->toutPost()], null, 422);
        }

        return $this->rediriger($requete, '/admin/caisse#comptes', 'caisse.reglages.messages.comptes');
    }

    public function ajouterCaisse(Request $requete): Response
    {
        $erreurs = $this->reglages->ajouterCaisse($requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->afficher($requete, ['nouvelle' => $erreurs], ['nouvelle' => $requete->toutPost()], null, 422);
        }

        return $this->rediriger($requete, '/admin/caisse#caisses', 'caisse.reglages.messages.caisse_ajoutee');
    }

    public function modifierCaisse(Request $requete, string $id): Response
    {
        $caisse = $this->caisse($id);
        try {
            $erreurs = $this->reglages->modifierCaisse($caisse, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, [], [], $e->cleMessage, 409);
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, ['caisse_'.$caisse->id => $erreurs], ['caisse_'.$caisse->id => $requete->toutPost()], null, 422);
        }

        return $this->rediriger($requete, '/admin/caisse#caisses', 'caisse.reglages.messages.caisse_modifiee');
    }

    public function parDefaut(Request $requete, string $id): Response
    {
        try {
            $this->reglages->definirParDefaut($this->caisse($id), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, [], [], $e->cleMessage, 409);
        }

        return $this->rediriger($requete, '/admin/caisse#caisses', 'caisse.reglages.messages.caisse_defaut');
    }

    public function modifierNature(Request $requete, string $id): Response
    {
        $nature = $this->referentiels->nature((int) $id);
        if (null === $nature) {
            throw HttpException::introuvable();
        }
        try {
            $erreurs = $this->reglages->modifierNature($nature, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, [], [], $e->cleMessage, 409);
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, ['nature_'.$nature->id => $erreurs], ['nature_'.$nature->id => $requete->toutPost()], null, 422);
        }

        return $this->rediriger($requete, '/admin/caisse#natures', 'caisse.reglages.messages.nature');
    }

    /**
     * @param array<string, array<string, string>> $erreurs par formulaire
     * @param array<string, array<string, mixed>> $saisies par formulaire
     * @param array{ok: bool, messages: list<array{cle: string, parametres: array<string, string>}>}|null $verification
     */
    private function afficher(Request $requete, array $erreurs, array $saisies, ?string $general, int $statut = 200, ?array $verification = null): Response
    {
        $comptes = $this->reglages->comptes();

        return $this->vues->reponse('@caisse/reglages.html.twig', [
            'caisses' => $this->referentiels->caisses(),
            'natures' => $this->referentiels->natures(),
            'comptes' => array_map('strval', array_merge($comptes, array_intersect_key($saisies['comptes'] ?? [], $comptes))),
            'seuil' => \is_string($saisies['comptes']['seuil'] ?? null) ? $saisies['comptes']['seuil'] : Montant::saisie($this->reglages->seuilRemise()),
            'erreurs' => $erreurs,
            'saisies' => $saisies,
            'general' => $general,
            'paheko' => $this->passerelle->reglagesActuels(),
            'paheko_active' => $this->passerelle->active(),
            'verification' => $verification,
            'envois' => $this->envois->recents(),
            'compteurs_envois' => $this->envois->compteurs(),
        ], $requete, $statut);
    }

    private function caisse(string $id): Caisse
    {
        $caisse = $this->referentiels->caisse((int) $id);
        if (null === $caisse) {
            throw HttpException::introuvable();
        }

        return $caisse;
    }
}
