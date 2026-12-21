<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Http;

use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Sco\Infrastructure\AccesDepot;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Service\ConflitDeVersion;
use Blobora\Modules\Sco\Service\EnfantsSco;
use Blobora\Modules\Sco\Service\GestionAcces;

/** « Accès de l'enfant » (SPECIFICATION §3.3) : parent rattaché ou gestionnaire seulement. */
final class AccesController extends ControleurSco
{
    public function __construct(
        Vues $vues,
        EnfantsSco $enfants,
        InscriptionDepot $inscriptions,
        private readonly AccesDepot $acces,
        private readonly GestionAcces $gestion,
    ) {
        parent::__construct($vues, $enfants, $inscriptions);
    }

    public function page(Request $requete, string $enfant): Response
    {
        $e = $this->gerable($requete, (int) $enfant);

        return $this->vues->reponse('@sco/acces.html.twig', ['enfant' => $e, 'acces' => $this->acces->de($e->id), 'erreurs' => []], $requete);
    }

    public function enregistrer(Request $requete, string $enfant): Response
    {
        $e = $this->gerable($requete, (int) $enfant);
        try {
            $this->gestion->enregistrer($e, $requete->toutPost(), $this->utilisateur($requete));
        } catch (ConflitDeVersion) {
            return $this->vues->reponse('@sco/acces.html.twig', ['enfant' => $e, 'acces' => $this->acces->de($e->id), 'erreurs' => ['general' => ConflitDeVersion::CLE]], $requete, 409);
        }

        return $this->rediriger($requete, '/vie-scolaire/enfants/'.$e->id.'/acces', 'sco.acces.messages.enregistre');
    }

    private function gerable(Request $requete, int $id): \Blobora\Core\Domain\Enfant\Enfant
    {
        if (null !== $this->invitation($requete)) {
            throw HttpException::introuvable();
        }
        $e = $this->enfant($requete, $id);

        return $this->enfants->peutGerer($this->utilisateur($requete), $e) ? $e : throw HttpException::interdit();
    }
}
