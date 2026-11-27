<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Accueil;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\AFaireInterface;
use PortailAsso\Core\Kernel\Module\ElementAFaire;
use PortailAsso\Core\Kernel\Module\Urgence;
use PortailAsso\Modules\Caisse\Domain\Montant;
use PortailAsso\Modules\Caisse\Infrastructure\EncaissementDepot;
use PortailAsso\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;
use PortailAsso\Modules\Caisse\Permissions;
use PortailAsso\Modules\Caisse\Service\ReglagesCaisse;

/** « Remise en banque à faire » : caisse dont le solde dépasse le seuil réglable (300 € par défaut). */
final class AFaireCaisse implements AFaireInterface
{
    public function __construct(
        private readonly EncaissementDepot $encaissements,
        private readonly ReferentielsCaisseDepot $referentiels,
        private readonly ReglagesCaisse $reglages,
    ) {
    }

    public function id(): string
    {
        return 'caisse.remises_a_faire';
    }

    public function permission(): string
    {
        return Permissions::REMETTRE;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        $seuil = $this->reglages->seuilRemise();
        $soldes = $this->encaissements->soldes();
        $elements = [];
        foreach ($this->referentiels->caisses() as $caisse) {
            $solde = ($soldes[$caisse->id]['especes'] ?? 0) + ($soldes[$caisse->id]['cheques'] ?? 0);
            if ($solde >= $seuil) {
                $elements[] = new ElementAFaire(Urgence::Attention, 'caisse.a_faire.etiquette', 'caisse.a_faire.remise',
                    ['caisse' => $caisse->libelle, 'solde' => Montant::afficher($solde)], '/caisse/remises/nouvelle?caisse='.$caisse->id, 'caisse.a_faire.action');
            }
        }

        return $elements;
    }
}
