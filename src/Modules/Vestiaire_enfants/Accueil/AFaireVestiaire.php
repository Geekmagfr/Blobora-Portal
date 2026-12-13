<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Accueil;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\Urgence;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\DemandeDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\PretDepot;
use Blobora\Modules\Vestiaire_enfants\Permissions;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionPrets;
use Blobora\Modules\Vestiaire_enfants\Service\PorteeEnfants;

/**
 * « À faire » de la vestiaire sur l'accueil : demandes reçues en cours, retours
 * signalés à valider et prêts en retard (pour le propriétaire, ou pour qui supervise).
 */
final class AFaireVestiaire implements AFaireInterface
{
    public function __construct(
        private readonly PorteeEnfants $portee,
        private readonly DemandeDepot $demandes,
        private readonly PretDepot $prets,
        private readonly Foyers $foyers,
        private readonly Policy $policy,
    ) {
    }

    public function id(): string
    {
        return 'vestiaire_enfants.vestiaire';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        // Portée des enfants (VDE-03) : seulement les vêtements des enfants que ce compte voit.
        $this->portee->fixer($utilisateur);
        $foyer = $this->foyers->de($utilisateur);
        $superviseur = $this->policy->autorise($utilisateur, Permissions::SUPERVISER);
        if (null === $foyer && !$superviseur) {
            return [];
        }
        $elements = [];
        $demandes = null !== $foyer ? $this->demandes->recues($foyer, true) : $this->demandes->toutes(true);
        if ([] !== $demandes) {
            $elements[] = new ElementAFaire(Urgence::Attention, 'vestiaire_enfants.a_faire.etiquette', 'vestiaire_enfants.a_faire.demandes', ['nombre' => \count($demandes)],
                '/vestiaire-enfants/demandes', 'vestiaire_enfants.a_faire.repondre');
        }
        $aValider = $this->prets->aValider($superviseur && null === $foyer ? null : $foyer);
        if ([] !== $aValider) {
            $elements[] = new ElementAFaire(Urgence::Attention, 'vestiaire_enfants.a_faire.etiquette', 'vestiaire_enfants.a_faire.retours', ['nombre' => \count($aValider)],
                '/vestiaire-enfants/prets?filtre=a_valider', 'vestiaire_enfants.a_faire.valider');
        }
        $retards = $this->prets->enRetard(GestionPrets::aujourdhui(), $superviseur && null === $foyer ? null : $foyer);
        if ([] !== $retards) {
            $elements[] = new ElementAFaire(Urgence::Urgent, 'vestiaire_enfants.a_faire.etiquette', 'vestiaire_enfants.a_faire.retards', ['nombre' => \count($retards)],
                '/vestiaire-enfants/prets?filtre=en_retard', 'vestiaire_enfants.a_faire.voir');
        }

        return $elements;
    }
}
