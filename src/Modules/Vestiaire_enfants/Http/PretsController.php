<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Domain\ReglesPret;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\PretDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\RegroupementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionPrets;
use Blobora\Modules\Vestiaire_enfants\Service\Notifications;

/** Prêts (SPECIFICATION §4.3) : liste par lot, prêt groupé, retour en deux temps. */
final class PretsController extends ControleurVestiaire
{
    public function __construct(
        Foyers $foyers,
        Policy $policy,
        PhotoService $photos,
        private readonly Vues $vues,
        private readonly PretDepot $prets,
        private readonly VetementDepot $vetements,
        private readonly RegroupementDepot $regroupements,
        private readonly GestionPrets $gestion,
        private readonly Notifications $notifications,
    ) {
        parent::__construct($foyers, $policy, $photos);
    }

    public function liste(Request $requete): Response
    {
        $filtre = \in_array($requete->query('filtre'), ['en_retard', 'a_valider'], true) ? (string) $requete->query('filtre') : 'tous';

        return $this->vues->reponse('@vestiaire_enfants/prets/liste.html.twig', [
            'filtre' => $filtre,
            'lots' => $this->prets->lotsActifs($filtre, GestionPrets::aujourdhui()),
            'compteurs' => $this->prets->compteurs(GestionPrets::aujourdhui()),
            'foyers' => $this->annuaire(),
            'aujourdhui' => GestionPrets::aujourdhui(),
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        $codes = self::codes($requete);
        $depuis = null;
        foreach (['ensemble', 'lot'] as $type) {
            $code = $requete->query($type);
            if (\is_string($code) && null !== ($g = $this->regroupements->parCode($code))) {
                $depuis = $g;
                // Vêtements disponibles du regroupement : actifs et non prêtés.
                $codes = array_map(static fn (array $v): string => (string) $v['code'], array_filter($this->vetements->duRegroupement((int) $g['id'], true), static fn (array $v): bool => null === $v['pret_id']));
            }
        }

        return $this->formulaire($requete, $codes, $depuis, [], null);
    }

    public function creer(Request $requete): Response
    {
        $codes = self::codes($requete);
        $vetements = $this->vetements->parCodes($codes);
        $emprunteur = $requete->post('emprunteur');
        try {
            $lot = $this->gestion->preter(array_map(static fn (array $v): int => (int) $v['id'], $vetements), \is_string($emprunteur) && ctype_digit($emprunteur) ? (int) $emprunteur : 0,
                self::date($requete, 'retour_prevu'), self::texte($requete, 'commentaire'), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $codes, null, $requete->toutPost(), $e, 409);
        }

        return $this->rediriger($requete, '/vestiaire-enfants/prets/'.$lot, 'vestiaire_enfants.prets.messages.prete', 'succes', ['nombre' => \count($vetements)]);
    }

    public function lot(Request $requete, string $code): Response
    {
        $actifs = $this->prets->actifsDuLot($code);
        if ([] === $actifs && !$this->prets->lotExiste($code)) {
            throw self::introuvable();
        }
        $foyer = $this->foyer($requete);
        $superviseur = $this->superviseur($requete);
        $lignes = [];
        foreach ($actifs as $p) {
            $valider = ReglesPret::peutValider($foyer, null === $p['proprietaire_id'] ? null : (int) $p['proprietaire_id'], $superviseur);
            $lignes[] = $p + ['peut_valider' => $valider, 'peut_signaler' => ReglesPret::peutSignaler($foyer, (int) $p['emprunteur_id'], $p['retour_signale_le'], $valider),
                'en_retard' => ReglesPret::enRetard('actif', $p['retour_prevu'], $p['retour_signale_le'], GestionPrets::aujourdhui())];
        }

        return $this->vues->reponse('@vestiaire_enfants/prets/lot.html.twig', [
            'code' => $code,
            'lignes' => $lignes,
            'miniatures' => $this->photos->principales('vestiaire_enfants.vetement', array_map(static fn (array $p): int => (int) $p['vetement_id'], $actifs)),
            'peut_valider' => [] !== array_filter($lignes, static fn (array $l): bool => $l['peut_valider']),
            'peut_signaler' => [] !== array_filter($lignes, static fn (array $l): bool => $l['peut_signaler']),
            'signales' => [] !== array_filter($lignes, static fn (array $l): bool => null !== $l['retour_signale_le'] && $l['peut_valider']),
            'foyers' => $this->annuaire(),
            'courriels' => $this->notifications->actives(),
        ], $requete);
    }

    public function rendre(Request $requete, string $code): Response
    {
        return $this->operation($requete, $code, function (array $ids) use ($requete): array {
            $n = $this->gestion->rendre($ids, $this->utilisateur($requete), $this->superviseur($requete));

            return ['vestiaire_enfants.prets.messages.rendus', ['nombre' => $n]];
        });
    }

    public function signaler(Request $requete, string $code): Response
    {
        return $this->operation($requete, $code, function (array $ids) use ($requete): array {
            $r = $this->gestion->signalerRetour($ids, self::texte($requete, 'commentaire'), $this->utilisateur($requete), $this->superviseur($requete));

            return [$r['prevenu'] ? 'vestiaire_enfants.prets.messages.signales_prevenu' : 'vestiaire_enfants.prets.messages.signales', ['nombre' => $r['nombre']]];
        });
    }

    public function refuser(Request $requete, string $code): Response
    {
        return $this->operation($requete, $code, function (array $ids) use ($requete): array {
            $r = $this->gestion->refuserRetour($ids, self::texte($requete, 'commentaire'), $this->utilisateur($requete), $this->superviseur($requete));

            return [$r['prevenu'] ? 'vestiaire_enfants.prets.messages.refuses_prevenu' : 'vestiaire_enfants.prets.messages.refuses', ['nombre' => $r['nombre']]];
        });
    }

    /** @param callable(list<int>): array{0: string, 1: array<string, scalar>} $operation */
    private function operation(Request $requete, string $code, callable $operation): Response
    {
        $ids = self::entiers($requete, 'pret');
        $retour = \is_string($requete->post('retour')) && 1 === preg_match('#^/vestiaire-enfants/vetements/[A-Za-z0-9]{10}$#', (string) $requete->post('retour')) ? (string) $requete->post('retour') : '/vestiaire-enfants/prets/'.$code;
        // Seuls les prêts de ce lot sont concernés.
        $duLot = array_map(static fn (array $p): int => (int) $p['id'], $this->prets->actifsDuLot($code));
        $ids = array_values(array_intersect($ids, $duLot));
        if ([] === $ids) {
            return $this->rediriger($requete, $retour, 'vestiaire_enfants.prets.erreurs.aucun_coche', 'erreur');
        }
        try {
            [$message, $parametres] = $operation($ids);
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, $retour, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, $retour, $message, 'succes', $parametres);
    }

    /**
     * @param list<string> $codes
     * @param array<string, mixed>|null $depuis regroupement d'origine
     * @param array<string, mixed> $saisie
     */
    private function formulaire(Request $requete, array $codes, ?array $depuis, array $saisie, ?OperationRefusee $erreur, int $statut = 200): Response
    {
        $vetements = $this->vetements->parCodes($codes);
        $foyer = $this->foyer($requete);

        return $this->vues->reponse('@vestiaire_enfants/prets/formulaire.html.twig', [
            'vetements' => $vetements,
            'coches' => [] === $saisie ? array_map(static fn (array $v): string => (string) $v['code'], $vetements) : self::codes($requete),
            'miniatures' => $this->miniatures($vetements),
            'depuis' => $depuis,
            'saisie' => array_map(static fn (mixed $x): string => \is_scalar($x) ? (string) $x : '', array_diff_key($saisie, ['v' => 1, '_csrf' => 1])),
            'erreur' => $erreur,
            'foyers' => $this->annuaire(),
            'foyer' => $foyer,
            'aujourdhui' => GestionPrets::aujourdhui(),
        ], $requete, $statut);
    }
}
