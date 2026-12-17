<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\JalonDepot;
use Blobora\Modules\Maison_patrimoine\Service\ConflitDeVersion;
use Blobora\Modules\Maison_patrimoine\Service\GestionJalons;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;

/** Jalons d'un chantier (SPECIFICATION §4.3). */
final class JalonsController extends ControleurMaison
{
    public function __construct(
        Policy $policy,
        ChantierDepot $chantiers,
        private readonly Vues $vues,
        private readonly JalonDepot $jalons,
        private readonly GestionJalons $gestion,
        private readonly ChantiersController $fiche,
    ) {
        parent::__construct($policy, $chantiers);
    }

    public function creer(Request $requete, string $code): Response
    {
        $c = $this->chantier($code);
        $erreurs = $this->gestion->creer($c, $requete->toutPost(), $this->utilisateur($requete));
        if ([] !== $erreurs) {
            return $this->fiche->afficher($requete, $c, ['erreurs_jalon' => $erreurs, 'valeurs_jalon' => self::saisie($requete)], 422);
        }

        return $this->rediriger($requete, self::adresse($code, '#jalons'), 'maison_patrimoine.jalons.messages.ajoute');
    }

    public function edition(Request $requete, string $code, string $id): Response
    {
        [$c, $j] = $this->trouver($code, $id);

        return $this->formulaire($requete, $c, $j, array_map(static fn (mixed $v): string => (string) $v, $j), [], 200);
    }

    public function enregistrer(Request $requete, string $code, string $id): Response
    {
        [$c, $j] = $this->trouver($code, $id);
        try {
            $erreurs = $this->gestion->modifier($c, $j, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->formulaire($requete, $c, $j, self::saisie($requete), ['general' => ConflitDeVersion::CLE], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $c, $j, self::saisie($requete), $erreurs, 422);
        }

        return $this->rediriger($requete, self::adresse($code, '#jalons'), 'maison_patrimoine.jalons.messages.enregistre');
    }

    public function commencer(Request $requete, string $code, string $id): Response
    {
        return $this->avancer($requete, $code, $id, false);
    }

    public function terminer(Request $requete, string $code, string $id): Response
    {
        return $this->avancer($requete, $code, $id, true);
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
        [$c, $j] = $this->trouver($code, $id);
        $this->gestion->supprimer($c, $j, $this->utilisateur($requete));

        return $this->rediriger($requete, self::adresse($code, '#jalons'), 'maison_patrimoine.jalons.messages.supprime');
    }

    private function avancer(Request $requete, string $code, string $id, bool $terminer): Response
    {
        [$c, $j] = $this->trouver($code, $id);
        try {
            $this->gestion->avancer($c, $j, $terminer, (int) $requete->post('version', '0'), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->rediriger($requete, self::adresse($code, '#jalons'), ConflitDeVersion::CLE, 'erreur');
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, self::adresse($code, '#jalons'), $e->cleMessage, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, self::adresse($code, '#jalons'), $terminer ? 'maison_patrimoine.jalons.messages.termine' : 'maison_patrimoine.jalons.messages.commence');
    }

    private function deplacer(Request $requete, string $code, string $id, int $sens): Response
    {
        [$c, $j] = $this->trouver($code, $id);
        $this->gestion->deplacer($c, (int) $j['id'], $sens, $this->utilisateur($requete));

        return $this->rediriger($requete, self::adresse($code, '#jalon-'.$j['id']));
    }

    /**
     * Un jalon n'est trouvé que dans son propre chantier.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function trouver(string $code, string $id): array
    {
        $c = $this->chantier($code);

        return [$c, $this->jalons->parId((int) $id, (int) $c['id']) ?? throw HttpException::introuvable()];
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $j
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaire(Request $requete, array $c, array $j, array $valeurs, array $erreurs, int $statut): Response
    {
        return $this->vues->reponse('@maison_patrimoine/jalons/formulaire.html.twig', [
            'c' => $c, 'j' => $j, 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'aujourdhui' => Saisie::aujourdhui()->format('Y-m-d'),
        ], $requete, $statut);
    }
}
