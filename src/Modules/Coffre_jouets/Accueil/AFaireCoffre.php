<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Accueil;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\Urgence;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Infrastructure\PretDepot;
use Blobora\Modules\Coffre_jouets\Permissions;
use Blobora\Modules\Coffre_jouets\Service\GestionJouets;

/** « À faire » (SPECIFICATION §4.7) : fiches à compléter (qui peut modifier) ; prêts en retard (qui peut prêter). */
final class AFaireCoffre implements AFaireInterface
{
    public function __construct(
        private readonly JouetDepot $jouets,
        private readonly Policy $policy,
        private readonly PretDepot $prets,
    ) {
    }

    public function id(): string
    {
        return 'coffre_jouets.coffre';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        $elements = [];
        if ($this->policy->autorise($utilisateur, Permissions::MODIFIER)) {
            $nombre = $this->jouets->nombreACompleter();
            if ($nombre > 0) {
                $elements[] = new ElementAFaire(Urgence::Attention, 'coffre_jouets.a_faire.etiquette', 'coffre_jouets.a_faire.a_completer', ['nombre' => $nombre],
                    '/coffre-jouets/jouets?a_completer=1', 'coffre_jouets.a_faire.completer');
            }
        }

        if ($this->policy->autorise($utilisateur, Permissions::PRETER)) {
            $retards = $this->prets->nombreEnRetard(GestionJouets::aujourdhui()->format('Y-m-d'));
            if ($retards > 0) {
                $elements[] = new ElementAFaire(Urgence::Urgent, 'coffre_jouets.a_faire.etiquette', 'coffre_jouets.a_faire.retards', ['nombre' => $retards],
                    '/coffre-jouets/prets?onglet=en_retard', 'coffre_jouets.a_faire.voir_retards');
            }
        }

        return $elements;
    }
}
