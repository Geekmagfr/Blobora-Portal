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
use PortailAsso\Modules\Caisse\Domain\Remise;
use PortailAsso\Modules\Caisse\Infrastructure\EncaissementDepot;
use PortailAsso\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;
use PortailAsso\Modules\Caisse\Infrastructure\RemiseDepot;
use PortailAsso\Modules\Caisse\Service\GestionRemises;

/** Remises en banque (§3.4) : choisir la caisse, cocher ce qu'on dépose, enregistrer. */
final class RemisesController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly GestionRemises $gestion,
        private readonly RemiseDepot $remises,
        private readonly EncaissementDepot $encaissements,
        private readonly ReferentielsCaisseDepot $referentiels,
    ) {
    }

    public function liste(Request $requete): Response
    {
        return $this->vues->reponse('@caisse/remises/liste.html.twig', [
            'remises' => array_map(static fn (Remise $r): array => ['r' => $r, 'total' => Montant::afficher($r->totalCentimes())], $this->remises->recentes()),
            'caisses' => $this->referentiels->caisses(true),
        ], $requete);
    }

    public function formulaire(Request $requete): Response
    {
        $caisse = $this->caisse($requete->query('caisse'));
        if (null === $caisse) {
            $caisses = $this->referentiels->caisses(true);
            if (1 !== \count($caisses)) {
                return $this->vues->reponse('@caisse/remises/choisir.html.twig', ['caisses' => $caisses], $requete);
            }
            $caisse = $caisses[0];
        }

        return $this->afficher($requete, $caisse, ['date' => (new \DateTimeImmutable('today'))->format('Y-m-d'), 'reference' => ''], null, []);
    }

    public function remettre(Request $requete): Response
    {
        $caisse = $this->caisse($requete->post('caisse'));
        if (null === $caisse) {
            throw HttpException::introuvable();
        }
        $saisie = $requete->toutPost();
        $valeurs = ['date' => \is_string($saisie['date'] ?? null) ? $saisie['date'] : '', 'reference' => \is_string($saisie['reference'] ?? null) ? $saisie['reference'] : ''];
        $coches = array_map('strval', array_filter(\is_array($saisie['encaissements'] ?? null) ? $saisie['encaissements'] : [], 'is_scalar'));
        try {
            [$numero, $erreurs] = $this->gestion->remettre($caisse, $saisie, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $caisse, $valeurs, $coches, ['general' => $e->cleMessage], 409);
        }
        if (null === $numero) {
            return $this->afficher($requete, $caisse, $valeurs, $coches, $erreurs, 422);
        }

        return $this->rediriger($requete, '/caisse/remises/'.$numero, 'caisse.remises.messages.enregistree', 'succes', ['numero' => $numero]);
    }

    public function fiche(Request $requete, string $numero): Response
    {
        return $this->afficherFiche($requete, $this->trouver($numero), []);
    }

    public function annuler(Request $requete, string $numero): Response
    {
        $remise = $this->trouver($numero);
        try {
            $this->gestion->annuler($remise, $requete->post('motif'), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficherFiche($requete, $remise, ['general' => $e->cleMessage], 409);
        }

        return $this->rediriger($requete, '/caisse/remises/'.$numero, 'caisse.remises.messages.annulee');
    }

    /**
     * @param array<string, string> $valeurs
     * @param list<string>|null $coches null : tout coché (première ouverture)
     * @param array<string, string> $erreurs
     */
    private function afficher(Request $requete, Caisse $caisse, array $valeurs, ?array $coches, array $erreurs, int $statut = 200): Response
    {
        $attente = $this->encaissements->nonRemis($caisse->id);
        $totaux = GestionRemises::totaux($attente);

        return $this->vues->reponse('@caisse/remises/formulaire.html.twig', [
            'caisse' => $caisse,
            'attente' => array_map(static fn ($e): array => ['e' => $e, 'montant' => Montant::afficher($e->montantCentimes), 'coche' => null === $coches || \in_array((string) $e->id, $coches, true)], $attente),
            'total_especes' => Montant::afficher($totaux['especes']),
            'total_cheques' => Montant::afficher($totaux['cheque']),
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'aujourdhui' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
        ], $requete, $statut);
    }

    /** @param array<string, string> $erreurs */
    private function afficherFiche(Request $requete, Remise $remise, array $erreurs, int $statut = 200): Response
    {
        return $this->vues->reponse('@caisse/remises/fiche.html.twig', [
            'r' => $remise,
            'especes' => Montant::afficher($remise->especesCentimes),
            'cheques' => Montant::afficher($remise->chequesCentimes),
            'total' => Montant::afficher($remise->totalCentimes()),
            'encaissements' => array_map(static fn ($e): array => ['e' => $e, 'montant' => Montant::afficher($e->montantCentimes)], $this->encaissements->deRemise($remise->id)),
            'erreurs' => $erreurs,
        ], $requete, $statut);
    }

    private function trouver(string $numero): Remise
    {
        $remise = $this->remises->parNumero($numero);
        if (null === $remise) {
            throw HttpException::introuvable();
        }

        return $remise;
    }

    private function caisse(mixed $id): ?Caisse
    {
        if (!\is_scalar($id) || 1 !== preg_match('/^[1-9]\d{0,18}$/', (string) $id)) {
            return null;
        }
        $caisse = $this->referentiels->caisse((int) $id);

        return null !== $caisse && $caisse->actif ? $caisse : null;
    }
}
