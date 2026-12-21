<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Http;

use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\Courriels;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Sco\Infrastructure\AnneeDepot;
use Blobora\Modules\Sco\Service\ConflitDeVersion;
use Blobora\Modules\Sco\Service\GestionAnnees;
use Blobora\Modules\Sco\Service\ReglagesSco;

/** Administration → Vie scolaire (SPECIFICATION §4.1, §4.5) : années scolaires et heure du rappel. */
final class ReglagesController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly AnneeDepot $annees,
        private readonly GestionAnnees $gestion,
        private readonly ReglagesSco $reglages,
        private readonly Courriels $courriels,
    ) {
    }

    public function page(Request $requete): Response
    {
        return $this->afficher($requete, [], [], [], 200);
    }

    public function creerAnnee(Request $requete): Response
    {
        $erreurs = $this->gestion->creer($requete->toutPost(), $this->utilisateur($requete));

        return [] !== $erreurs ? $this->afficher($requete, $erreurs, self::saisie($requete), [], 422)
            : $this->rediriger($requete, '/admin/vie-scolaire', 'sco.annees.messages.creee');
    }

    public function editionAnnee(Request $requete, string $id): Response
    {
        $a = $this->annee($id);

        return $this->vues->reponse('@sco/admin/annee.html.twig', ['a' => $a, 'valeurs' => array_map(static fn (mixed $v): string => (string) $v, $a), 'erreurs' => []], $requete);
    }

    public function enregistrerAnnee(Request $requete, string $id): Response
    {
        $a = $this->annee($id);
        try {
            $erreurs = $this->gestion->modifier($a, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            $erreurs = ['general' => ConflitDeVersion::CLE];
        }
        if ([] !== $erreurs) {
            return $this->vues->reponse('@sco/admin/annee.html.twig', ['a' => $a, 'valeurs' => self::saisie($requete), 'erreurs' => $erreurs], $requete,
                isset($erreurs['general']) ? 409 : 422);
        }

        return $this->rediriger($requete, '/admin/vie-scolaire', 'sco.annees.messages.enregistree');
    }

    public function supprimerAnnee(Request $requete, string $id): Response
    {
        try {
            $this->gestion->supprimer($this->annee($id), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/vie-scolaire', $e->getMessage(), 'erreur');
        }

        return $this->rediriger($requete, '/admin/vie-scolaire', 'sco.annees.messages.supprimee');
    }

    public function enregistrerRappel(Request $requete): Response
    {
        $erreurs = $this->reglages->enregistrer($requete->toutPost(), $this->utilisateur($requete));

        return [] !== $erreurs ? $this->afficher($requete, [], [], $erreurs, 422)
            : $this->rediriger($requete, '/admin/vie-scolaire', 'sco.reglages.messages.enregistre');
    }

    /** Format des noms des camarades et des adultes saisis en texte (SPECIFICATION §8). */
    public function enregistrerCamarades(Request $requete): Response
    {
        $this->reglages->enregistrerCamarades($requete->toutPost(), $this->utilisateur($requete));

        return $this->rediriger($requete, '/admin/vie-scolaire', 'sco.reglages.messages.enregistre');
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $erreursRappel
     */
    private function afficher(Request $requete, array $erreurs, array $valeurs, array $erreursRappel, int $statut): Response
    {
        return $this->vues->reponse('@sco/admin/page.html.twig', ['annees' => $this->annees->toutes(), 'erreurs' => $erreurs, 'valeurs' => $valeurs,
            'erreurs_rappel' => $erreursRappel, 'heure_rappel' => $this->reglages->heureRappel(), 'initiale_camarades' => $this->reglages->initialeCamarades(), 'courriels_actifs' => $this->courriels->actif()], $requete, $statut);
    }

    /** @return array<string, mixed> */
    private function annee(string $id): array
    {
        foreach ($this->annees->toutes() as $a) {
            if ((int) $a['id'] === (int) $id) {
                return $a;
            }
        }

        throw HttpException::introuvable();
    }

    /** @return array<string, string> */
    private static function saisie(Request $requete): array
    {
        return array_map(static fn (mixed $v): string => \is_scalar($v) ? (string) $v : '', $requete->toutPost());
    }
}
