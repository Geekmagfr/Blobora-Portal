<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ComparaisonDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionPhotos;

/** Comparaisons Avant / Après d'un chantier (SPECIFICATION §4.5.2). */
final class ComparaisonsController extends ControleurMaison
{
    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly ComparaisonDepot $comparaisons,
        private readonly GestionPhotos $gestion,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function nouvelle(Request $requete, string $code): Response
    {
        $c = $this->chantier($code);

        return $this->formulaire($requete, $c, null, GestionPhotos::proposer($this->gestion->galerie((int) $c['id'])), [], 200);
    }

    public function creer(Request $requete, string $code): Response
    {
        return $this->valider($requete, $this->chantier($code), null);
    }

    public function edition(Request $requete, string $code, string $id): Response
    {
        [$c, $comparaison] = $this->trouver($code, $id);

        return $this->formulaire($requete, $c, $comparaison, array_map(static fn (mixed $v): string => (string) $v, $comparaison), [], 200);
    }

    public function enregistrer(Request $requete, string $code, string $id): Response
    {
        [$c, $comparaison] = $this->trouver($code, $id);

        return $this->valider($requete, $c, $comparaison);
    }

    public function monter(Request $requete, string $code, string $id): Response
    {
        return $this->deplacer($requete, $code, $id, -1);
    }

    public function descendre(Request $requete, string $code, string $id): Response
    {
        return $this->deplacer($requete, $code, $id, 1);
    }

    public function supprimer(Request $requete, string $code, string $id): Response
    {
        [$c, $comparaison] = $this->trouver($code, $id);
        $this->gestion->supprimerComparaison($c, $comparaison, $this->utilisateur($requete));

        return $this->rediriger($requete, self::adresse($code, '#comparaisons'), 'maison_patrimoine.comparaisons.messages.supprimee');
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed>|null $comparaison
     */
    private function valider(Request $requete, array $c, ?array $comparaison): Response
    {
        try {
            $erreurs = $this->gestion->comparer($c, $comparaison, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $c, $comparaison, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, $comparaison, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::adresse((string) $c['code'], '#comparaisons'), 'maison_patrimoine.comparaisons.messages.enregistree');
    }

    private function deplacer(Request $requete, string $code, string $id, int $sens): Response
    {
        [$c, $comparaison] = $this->trouver($code, $id);
        $this->gestion->deplacerComparaison($c, (int) $comparaison['id'], $sens, $this->utilisateur($requete));

        return $this->rediriger($requete, self::adresse($code, '#comparaison-'.$comparaison['id']));
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function trouver(string $code, string $id): array
    {
        $c = $this->chantier($code);

        return [$c, $this->comparaisons->parId((int) $id, (int) $c['id']) ?? throw HttpException::introuvable()];
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed>|null $comparaison
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, array $c, ?array $comparaison, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/comparaisons/formulaire.html.twig', [
            'c' => $c, 'comparaison' => $comparaison, 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'photos' => $this->gestion->galerie((int) $c['id']),
        ], $requete, $statut);
    }
}
