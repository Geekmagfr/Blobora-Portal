<?php

declare(strict_types=1);

namespace Blobora\Modules\Vetement\Accueil;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\Urgence;
use Blobora\Modules\Vetement\Infrastructure\DemandeDepot;
use Blobora\Modules\Vetement\Infrastructure\PretDepot;
use Blobora\Modules\Vetement\Permissions;
use Blobora\Modules\Vetement\Service\Foyers;
use Blobora\Modules\Vetement\Service\GestionPrets;

/**
 * « À faire » de la garde-robe sur l'accueil : demandes reçues en cours, retours
 * signalés à valider et prêts en retard (pour le propriétaire, ou pour qui supervise).
 */
final class AFaireGardeRobe implements AFaireInterface
{
    public function __construct(
        private readonly DemandeDepot $demandes,
        private readonly PretDepot $prets,
        private readonly Foyers $foyers,
        private readonly Policy $policy,
    ) {
    }

    public function id(): string
    {
        return 'vetement.garde_robe';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        $foyer = $this->foyers->de($utilisateur);
        $superviseur = $this->policy->autorise($utilisateur, Permissions::SUPERVISER);
        if (null === $foyer && !$superviseur) {
            return [];
        }
        $elements = [];
        $demandes = null !== $foyer ? $this->demandes->recues($foyer, true) : $this->demandes->toutes(true);
        if ([] !== $demandes) {
            $elements[] = new ElementAFaire(Urgence::Attention, 'vetement.a_faire.etiquette', 'vetement.a_faire.demandes', ['nombre' => \count($demandes)],
                '/garde-robe/demandes', 'vetement.a_faire.repondre');
        }
        $aValider = $this->prets->aValider($superviseur && null === $foyer ? null : $foyer);
        if ([] !== $aValider) {
            $elements[] = new ElementAFaire(Urgence::Attention, 'vetement.a_faire.etiquette', 'vetement.a_faire.retours', ['nombre' => \count($aValider)],
                '/garde-robe/prets?filtre=a_valider', 'vetement.a_faire.valider');
        }
        $retards = $this->prets->enRetard(GestionPrets::aujourdhui(), $superviseur && null === $foyer ? null : $foyer);
        if ([] !== $retards) {
            $elements[] = new ElementAFaire(Urgence::Urgent, 'vetement.a_faire.etiquette', 'vetement.a_faire.retards', ['nombre' => \count($retards)],
                '/garde-robe/prets?filtre=en_retard', 'vetement.a_faire.voir');
        }

        return $elements;
    }
}
