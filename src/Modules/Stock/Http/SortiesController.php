<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Objet;
use PortailAsso\Modules\Stock\Domain\ReglesSortie;
use PortailAsso\Modules\Stock\Infrastructure\InterventionDepot;
use PortailAsso\Modules\Stock\Service\GestionSorties;

/**
 * « Vendre / Sortir » un objet et annuler une sortie (SPECIFICATION.md §11.2) :
 * formulaire dédié, réservé au gestionnaire.
 */
final class SortiesController extends ControleurAbstrait
{
    private const CHAMPS = ['type_sortie', 'date', 'tiers', 'prix', 'commentaire', 'version', 'encaisser', 'encaissement_moyen', 'encaissement_caisse', 'encaissement_cheque_numero', 'encaissement_cheque_banque'];

    public function __construct(
        private readonly Vues $vues,
        private readonly GestionSorties $gestion,
        private readonly ObjetsController $objets,
        private readonly TiersDepot $tiers,
        private readonly InterventionDepot $interventions,
    ) {
    }

    public function formulaire(Request $requete, string $code): Response
    {
        $objet = $this->objets->trouver($code);
        try {
            $this->gestion->exigerSortable($objet);
        } catch (OperationRefusee $e) {
            return $this->objets->afficherFiche($requete, $objet, ['general' => $e->cleMessage], 409);
        }

        $options = $this->gestion->optionsEncaissement();

        return $this->afficher($requete, $objet, [
            'encaisser' => '1',
            'encaissement_moyen' => $options['moyen_defaut'] ?? '',
            'encaissement_caisse' => $options['caisse_defaut'] ?? '',
            'date' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
            'prix' => null === $objet->prixVenteEnvisage ? '' : str_replace('.', ',', $objet->prixVenteEnvisage),
            'version' => (string) $objet->version,
        ], []);
    }

    public function sortir(Request $requete, string $code): Response
    {
        $objet = $this->objets->trouver($code);
        try {
            $erreurs = $this->gestion->sortir($objet, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficher($requete, $objet, $this->saisie($requete), ['general' => $e->cleMessage], 409);
        }
        if ([] !== $erreurs) {
            return $this->afficher($requete, $objet, $this->saisie($requete), $erreurs, 422);
        }

        $sortie = $this->objets->trouver($code)->sortieId;
        $encaissement = null === $sortie ? null : $this->gestion->encaissementDe($sortie);
        if (null !== $encaissement) {
            return $this->rediriger($requete, '/objets/'.$objet->code, 'stock.sorties.messages.sorti_encaisse', 'succes', ['numero' => $encaissement['numero']]);
        }

        return $this->rediriger($requete, '/objets/'.$objet->code, 'stock.sorties.messages.sorti');
    }

    public function annuler(Request $requete, string $code): Response
    {
        $objet = $this->objets->trouver($code);
        $encaissement = null === $objet->sortieId ? null : $this->gestion->encaissementDe($objet->sortieId);
        try {
            $this->gestion->annuler($objet, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->objets->afficherFiche($requete, $this->objets->trouver($code), ['general' => $e->cleMessage], 409);
        }

        if (null !== $encaissement) {
            // L'encaissement de la vente reste : on rappelle de l'annuler ou de rembourser (§3.5).
            return $this->rediriger($requete, '/objets/'.$objet->code, 'stock.sorties.messages.annulee_encaissee', 'alerte', ['numero' => $encaissement['numero']]);
        }

        return $this->rediriger($requete, '/objets/'.$objet->code, 'stock.sorties.messages.annulee');
    }

    /**
     * @param array<string, string> $valeurs
     * @param array<string, string> $erreurs
     */
    private function afficher(Request $requete, Objet $objet, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        $types = $this->gestion->typesProposes();

        return $this->vues->reponse('@stock/objets/sortie.html.twig', [
            'objet' => $objet,
            'valeurs' => $valeurs + array_fill_keys(self::CHAMPS, ''),
            'erreurs' => $erreurs,
            'options_types' => array_map(static fn ($v): array => ['valeur' => (string) $v->id, 'libelle' => $v->libelle], $types),
            'types_avec_tiers' => array_values(array_map(static fn ($v): string => (string) $v->id, array_filter($types, static fn ($v): bool => ReglesSortie::tiersObligatoire($v->code)))),
            'options_tiers' => $this->tiers->choix(null),
            'aujourdhui' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
            'interventions_ouvertes' => $this->interventions->nombreOuvertes($objet->id),
            'encaissement' => $this->gestion->optionsEncaissement(),
            'type_vente' => (string) (array_values(array_filter($types, static fn ($v): bool => GestionSorties::TYPE_VENTE === $v->code))[0]->id ?? ''),
        ], $requete, $statut);
    }

    /** @return array<string, string> */
    private function saisie(Request $requete): array
    {
        $saisie = [];
        foreach (self::CHAMPS as $champ) {
            $valeur = $requete->post($champ);
            $saisie[$champ] = \is_string($valeur) ? $valeur : '';
        }

        return $saisie;
    }
}
