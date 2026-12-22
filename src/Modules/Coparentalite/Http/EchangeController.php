<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Http;

use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Modules\Coparentalite\Permissions;
use Blobora\Modules\Coparentalite\Service\EchangesGarde;

/** Proposer un échange ou donner une réponse explicite, sans mutation GET. */
final class EchangeController extends ControleurAbstrait
{
    public function __construct(private readonly EnfantsInterface $enfants, private readonly Policy $policy, private readonly EchangesGarde $echanges)
    {
    }

    public function proposer(Request $requete, string $id): Response
    {
        $compte = $this->utilisateur($requete);
        if (!$this->policy->autorise($compte, Permissions::CREER)) {
            throw HttpException::interdit();
        }
        $enfant = $this->visible($compte, (int) $id);
        $resultat = $this->echanges->proposer($requete->toutPost(), $enfant, $compte);

        return null !== $resultat['erreur']
            ? $this->rediriger($requete, '/coparentalite/enfants/'.$enfant->id, $resultat['erreur'], 'erreur')
            : $this->rediriger($requete, '/coparentalite/enfants/'.$enfant->id, 'coparentalite.messages.proposition_envoyee');
    }

    public function repondre(Request $requete, string $id, string $propositionId): Response
    {
        $compte = $this->utilisateur($requete);
        if (!$this->policy->autorise($compte, Permissions::CREER)) {
            throw HttpException::interdit();
        }
        $enfant = $this->visible($compte, (int) $id);
        $action = $requete->post('action');
        $resultat = $this->echanges->repondre((int) $propositionId, \is_string($action) ? $action : '', $requete->toutPost(), $enfant, $compte);

        return null !== $resultat['erreur']
            ? $this->rediriger($requete, '/coparentalite/enfants/'.$enfant->id, $resultat['erreur'], 'erreur')
            : $this->rediriger($requete, '/coparentalite/enfants/'.$enfant->id, 'coparentalite.messages.reponse_enregistree');
    }

    private function visible(Utilisateur $compte, int $id): \Blobora\Core\Domain\Enfant\Enfant
    {
        return $this->enfants->enfant($compte, $id) ?? throw HttpException::introuvable();
    }
}
