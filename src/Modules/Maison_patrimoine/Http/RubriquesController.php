<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CahierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionCahier;
use Blobora\Modules\Maison_patrimoine\Service\GestionPhotos;

/** Rubriques du cahier des charges d'un chantier (SPECIFICATION §4.8). */
final class RubriquesController extends ControleurMaison
{
    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly CahierDepot $cahiers,
        private readonly GestionCahier $gestion,
        private readonly GestionPhotos $photos,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function nouvelle(Request $requete, string $code): Response
    {
        return $this->formulaire($requete, $this->cahier($code), null, [], [], 200);
    }

    public function creer(Request $requete, string $code): Response
    {
        $c = $this->cahier($code);
        try {
            $erreurs = $this->gestion->ajouter($c, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::adresse($code, '/cahier'), $e->cleMessage, 'erreur', $e->parametres);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, null, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::adresse($code, '/cahier'), 'maison_patrimoine.cahier.messages.ajoutee');
    }

    public function edition(Request $requete, string $code, string $id): Response
    {
        [$c, $r] = $this->trouver($code, $id);

        return $this->formulaire($requete, $c, $r, array_map(static fn (mixed $v): string => (string) $v, $r), [], 200);
    }

    public function enregistrer(Request $requete, string $code, string $id): Response
    {
        [$c, $r] = $this->trouver($code, $id);
        try {
            $erreurs = $this->gestion->modifier($c, $r, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $c, $r, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, $r, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::adresse($code, '/cahier#rubrique-'.$r['id']), 'maison_patrimoine.cahier.messages.enregistree');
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
        [$c, $r] = $this->trouver($code, $id);
        $this->gestion->supprimer($c, $r, $this->utilisateur($requete));

        return $this->rediriger($requete, self::adresse($code, '/cahier'), 'maison_patrimoine.cahier.messages.supprimee');
    }

    private function deplacer(Request $requete, string $code, string $id, int $sens): Response
    {
        [$c, $r] = $this->trouver($code, $id);
        $this->gestion->deplacer($c, (int) $r['id'], $sens, $this->utilisateur($requete));

        return $this->rediriger($requete, self::adresse($code, '/cahier#rubrique-'.$r['id']));
    }

    /** @return array<string, mixed> chantier dont le cahier est ouvert */
    private function cahier(string $code): array
    {
        $c = $this->chantier($code);

        return null === $this->cahiers->duChantier((int) $c['id']) ? throw HttpException::introuvable() : $c;
    }

    /**
     * Une rubrique n'est trouvée que dans son propre chantier.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function trouver(string $code, string $id): array
    {
        $c = $this->cahier($code);

        return [$c, $this->cahiers->rubrique((int) $id, (int) $c['id']) ?? throw HttpException::introuvable()];
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed>|null $r rubrique modifiée
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, array $c, ?array $r, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/cahier/rubrique.html.twig', [
            'c' => $c, 'r' => $r, 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'photos' => $this->photos->galerie((int) $c['id']), 'contenu_max' => GestionCahier::CONTENU_MAX,
        ], $requete, $statut);
    }
}
