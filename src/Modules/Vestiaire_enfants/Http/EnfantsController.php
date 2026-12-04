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
use Blobora\Modules\Vestiaire_enfants\Domain\Age;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\EnfantDepot;
use Blobora\Modules\Vestiaire_enfants\Permissions;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionEnfants;

/**
 * Enfants, dans l'espace du module (phase 56) : un parent ajoute, modifie,
 * archive ou met à la corbeille les enfants de son foyer ; un gestionnaire
 * (permission « gérer ») les gère tous.
 */
final class EnfantsController extends ControleurVestiaire
{
    public function __construct(
        Foyers $foyers,
        Policy $policy,
        PhotoService $photos,
        private readonly Vues $vues,
        private readonly EnfantDepot $enfants,
        private readonly GestionEnfants $gestion,
    ) {
        parent::__construct($foyers, $policy, $photos);
    }

    public function liste(Request $requete): Response
    {
        $gestionnaire = $this->gestionnaire($requete);
        $foyer = $this->foyer($requete);
        $aujourdhui = new \DateTimeImmutable('today');
        $enfants = [];
        foreach ($this->enfants->tous() as $e) {
            if (GestionEnfants::peutGerer($e, $foyer, $gestionnaire)) {
                $enfants[] = $e + ['age' => Age::depuis(null === $e['date_naissance'] ? null : new \DateTimeImmutable($e['date_naissance']), $aujourdhui)];
            }
        }

        return $this->vues->reponse('@vestiaire_enfants/enfants/liste.html.twig', [
            'enfants' => $enfants,
            'foyers' => $this->annuaire(),
            'sans_foyer' => null === $foyer && !$gestionnaire,
            'gestionnaire' => $gestionnaire,
        ], $requete);
    }

    public function nouveau(Request $requete): Response
    {
        $foyer = $this->foyerOuGestionnaire($requete);

        return $this->formulaire($requete, null, ['actif' => '1', 'foyers' => null === $foyer ? [] : [(string) $foyer]], []);
    }

    public function creer(Request $requete): Response
    {
        $foyer = $this->foyerOuGestionnaire($requete);
        $erreurs = $this->gestion->enregistrer(null, $requete->toutPost(), $this->utilisateur($requete), $foyer);
        if ([] !== $erreurs) {
            return $this->formulaire($requete, null, $requete->toutPost(), $erreurs, 422);
        }

        return $this->rediriger($requete, '/vestiaire-enfants/enfants', 'vestiaire_enfants.enfants.messages.cree');
    }

    public function fiche(Request $requete, string $id): Response
    {
        $e = $this->enfant($requete, (int) $id);

        return $this->formulaire($requete, $e, ['prenom' => $e['prenom'], 'date_naissance' => (string) $e['date_naissance'], 'actif' => $e['actif'] ? '1' : '',
            'version' => (string) $e['version'], 'foyers' => array_map('strval', $e['foyers'])], []);
    }

    public function enregistrer(Request $requete, string $id): Response
    {
        $e = $this->enfant($requete, (int) $id);
        try {
            $erreurs = $this->gestion->enregistrer($e['id'], $requete->toutPost(), $this->utilisateur($requete), $this->gestionnaire($requete) ? null : $this->foyer($requete));
        } catch (OperationRefusee $x) {
            $erreurs = ['general' => $x->cleMessage];
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $e, $requete->toutPost(), $erreurs, isset($erreurs['general']) ? 409 : 422);
        }

        return $this->rediriger($requete, '/vestiaire-enfants/enfants', 'vestiaire_enfants.enfants.messages.enregistre');
    }

    public function corbeille(Request $requete, string $id): Response
    {
        $e = $this->enfant($requete, (int) $id);
        $version = $requete->post('version');
        try {
            $prenom = $this->gestion->mettreALaCorbeille($e['id'], \is_string($version) && ctype_digit($version) ? (int) $version : 0, $this->utilisateur($requete));
        } catch (OperationRefusee $x) {
            return $this->rediriger($requete, '/vestiaire-enfants/enfants/'.$e['id'], $x->cleMessage, 'erreur', $x->parametres);
        }

        return $this->rediriger($requete, '/vestiaire-enfants/enfants', 'vestiaire_enfants.enfants.messages.corbeille', 'succes', ['prenom' => $prenom]);
    }

    private function gestionnaire(Request $requete): bool
    {
        return $this->policy->autorise($this->utilisateur($requete), Permissions::GERER);
    }

    /** Foyer du parent (null pour un gestionnaire) ; un parent sans foyer ne gère aucun enfant. */
    private function foyerOuGestionnaire(Request $requete): ?int
    {
        if ($this->gestionnaire($requete)) {
            return null;
        }

        return $this->foyer($requete) ?? throw HttpException::interdit();
    }

    /** @return array{id: int, prenom: string, date_naissance: ?string, actif: bool, version: int, is_demo: bool, foyers: list<int>, vetements: int, supprime_le: ?string} */
    private function enfant(Request $requete, int $id): array
    {
        $e = $this->enfants->parId($id) ?? throw self::introuvable();
        // Un enfant d'un autre foyer n'existe pas pour ce parent.
        if (!GestionEnfants::peutGerer($e, $this->foyer($requete), $this->gestionnaire($requete))) {
            throw self::introuvable();
        }

        return $e;
    }

    /**
     * @param array{id: int, prenom: string, date_naissance: ?string, actif: bool, version: int, is_demo: bool, foyers: list<int>, vetements: int, supprime_le: ?string}|null $enfant
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, ?array $enfant, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        $foyers = \is_array($valeurs['foyers'] ?? null) ? array_map('strval', $valeurs['foyers']) : [];
        unset($valeurs['foyers'], $valeurs['_csrf']);

        return $this->vues->reponse('@vestiaire_enfants/enfants/formulaire.html.twig', [
            'enfant' => $enfant,
            'valeurs' => array_map(static fn (mixed $x): string => \is_scalar($x) ? (string) $x : '', $valeurs),
            'foyers_coches' => $foyers,
            'erreurs' => $erreurs,
            'foyers' => $this->annuaire(),
            'mon_foyer' => $this->gestionnaire($requete) ? null : $this->foyer($requete),
            'aujourdhui' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
            'sans_vetement' => null !== $enfant && 0 === $this->enfants->nombreVetements($enfant['id']),
        ], $requete, $statut);
    }
}
