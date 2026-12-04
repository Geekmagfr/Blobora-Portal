<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Domain\StatutDemande;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\DemandeDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionDemandes;
use Blobora\Modules\Vestiaire_enfants\Service\GestionPrets;
use Blobora\Modules\Vestiaire_enfants\Service\Notifications;

/** Demandes de vêtements entre foyers (SPECIFICATION §4.5). */
final class DemandesController extends ControleurVestiaire
{
    public function __construct(
        Foyers $foyers,
        Policy $policy,
        PhotoService $photos,
        private readonly Vues $vues,
        private readonly DemandeDepot $demandes,
        private readonly VetementDepot $vetements,
        private readonly GestionDemandes $gestion,
        private readonly Notifications $notifications,
    ) {
        parent::__construct($foyers, $policy, $photos);
    }

    public function liste(Request $requete): Response
    {
        $foyer = $this->foyer($requete);
        $superviseur = $this->superviseur($requete);
        $onglet = \is_string($requete->query('onglet')) ? (string) $requete->query('onglet') : '';
        $permis = array_keys(array_filter(['recues' => null !== $foyer, 'envoyees' => null !== $foyer, 'toutes' => $superviseur]));
        if (!\in_array($onglet, $permis, true)) {
            $onglet = $permis[0] ?? 'recues';
        }
        $liste = match (true) {
            'toutes' === $onglet && $superviseur => $this->demandes->toutes(),
            'envoyees' === $onglet && null !== $foyer => $this->demandes->envoyees($foyer),
            null !== $foyer => $this->demandes->recues($foyer),
            default => [],
        };

        return $this->vues->reponse('@vestiaire_enfants/demandes/liste.html.twig', [
            'onglet' => $onglet,
            'onglets' => $permis,
            'demandes' => $liste,
            'foyer' => $foyer,
            'foyers' => $this->annuaire(),
            'aujourdhui' => GestionPrets::aujourdhui(),
            'sans_onglet' => null === $foyer && !$superviseur,
        ], $requete);
    }

    public function nouvelle(Request $requete): Response
    {
        return $this->formulaire($requete, self::codes($requete), [], null);
    }

    public function creer(Request $requete): Response
    {
        $codes = self::codes($requete);
        try {
            $r = $this->gestion->creer($this->utilisateur($requete), $this->vetements->parCodes($codes), self::date($requete, 'date_souhaitee'), self::texte($requete, 'message'));
        } catch (OperationRefusee $e) {
            return $this->formulaire($requete, $codes, $requete->toutPost(), $e, 409);
        }
        $message = $r['prevenu'] ? 'vestiaire_enfants.demandes.messages.creee_prevenu' : 'vestiaire_enfants.demandes.messages.creee';
        if ([] !== $r['ignores']) {
            return $this->rediriger($requete, '/vestiaire-enfants/demandes/'.$r['code'], 'vestiaire_enfants.demandes.messages.creee_ignores', 'succes', ['nombre' => $r['nombre'], 'liste' => implode(' ; ', $r['ignores'])]);
        }

        return $this->rediriger($requete, '/vestiaire-enfants/demandes/'.$r['code'], $message, 'succes', ['nombre' => $r['nombre']]);
    }

    public function fiche(Request $requete, string $code): Response
    {
        $d = $this->demande($requete, $code);
        $foyer = $this->foyer($requete);
        $superviseur = $this->superviseur($requete);
        $statut = StatutDemande::from((string) $d['statut']);

        return $this->vues->reponse('@vestiaire_enfants/demandes/fiche.html.twig', [
            'd' => $d,
            'statut' => $statut,
            'en_retard' => GestionDemandes::enRetard($d, GestionPrets::aujourdhui()),
            'peut_repondre' => $statut->ouverte() && GestionDemandes::peutRepondre($foyer, $d, $superviseur),
            'peut_annuler' => $statut->ouverte() && GestionDemandes::peutAnnuler($foyer, $d, $superviseur),
            'miniatures' => $this->photos->principales('vestiaire_enfants.vetement', array_map(static fn (array $x): int => (int) $x['vetement_id'], $d['vetements'])),
            'foyers' => $this->annuaire(),
            'courriels' => $this->notifications->actives(),
        ], $requete);
    }

    public function accepter(Request $requete, string $code): Response
    {
        return $this->repondre($requete, $code, fn (array $d): array => [$this->gestion->accepter($d, self::texte($requete, 'reponse'), $this->utilisateur($requete)) ? 'vestiaire_enfants.demandes.messages.acceptee_prevenu' : 'vestiaire_enfants.demandes.messages.acceptee', []]);
    }

    public function refuser(Request $requete, string $code): Response
    {
        return $this->repondre($requete, $code, fn (array $d): array => [$this->gestion->refuser($d, self::texte($requete, 'reponse'), $this->utilisateur($requete)) ? 'vestiaire_enfants.demandes.messages.refusee_prevenu' : 'vestiaire_enfants.demandes.messages.refusee', []]);
    }

    public function apporter(Request $requete, string $code): Response
    {
        return $this->repondre($requete, $code, function (array $d) use ($requete): array {
            $r = $this->gestion->apporter($d, $this->utilisateur($requete));

            return [[] === $r['ignores'] ? 'vestiaire_enfants.demandes.messages.apportee' : 'vestiaire_enfants.demandes.messages.apportee_ignores', ['nombre' => $r['deplaces'], 'liste' => implode(' ; ', $r['ignores'])]];
        });
    }

    public function annuler(Request $requete, string $code): Response
    {
        $d = $this->demande($requete, $code);
        if (!GestionDemandes::peutAnnuler($this->foyer($requete), $d, $this->superviseur($requete))) {
            throw HttpException::interdit();
        }
        try {
            $this->gestion->annuler($d, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/vestiaire-enfants/demandes/'.$code, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/vestiaire-enfants/demandes/'.$code, 'vestiaire_enfants.demandes.messages.annulee');
    }

    /** @param callable(array<string, mixed>): array{0: string, 1: array<string, scalar>} $operation */
    private function repondre(Request $requete, string $code, callable $operation): Response
    {
        $d = $this->demande($requete, $code);
        if (!GestionDemandes::peutRepondre($this->foyer($requete), $d, $this->superviseur($requete))) {
            throw HttpException::interdit();
        }
        try {
            [$message, $parametres] = $operation($d);
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/vestiaire-enfants/demandes/'.$code, $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/vestiaire-enfants/demandes/'.$code, $message, 'succes', $parametres);
    }

    /** @return array<string, mixed> demande visible par la personne (demandeur, destinataire ou superviseur) */
    private function demande(Request $requete, string $code): array
    {
        $d = $this->demandes->parCode($code) ?? throw self::introuvable();
        if (!GestionDemandes::peutVoir($this->foyer($requete), $d, $this->superviseur($requete))) {
            throw HttpException::interdit();
        }

        return $d;
    }

    /**
     * @param list<string> $codes
     * @param array<string, mixed> $saisie
     */
    private function formulaire(Request $requete, array $codes, array $saisie, ?OperationRefusee $erreur, int $statut = 200): Response
    {
        $vetements = $this->vetements->parCodes($codes);

        return $this->vues->reponse('@vestiaire_enfants/demandes/formulaire.html.twig', [
            'vetements' => $vetements,
            'coches' => [] === $saisie ? array_map(static fn (array $v): string => (string) $v['code'], $vetements) : $codes,
            'miniatures' => $this->miniatures($vetements),
            'saisie' => array_map(static fn (mixed $x): string => \is_scalar($x) ? (string) $x : '', array_diff_key($saisie, ['v' => 1, '_csrf' => 1])),
            'erreur' => $erreur,
            'foyer' => $this->foyer($requete),
            'foyers' => $this->annuaire(),
            'aujourdhui' => GestionPrets::aujourdhui(),
        ], $requete, $statut);
    }
}
