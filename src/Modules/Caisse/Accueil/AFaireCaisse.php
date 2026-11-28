<?php

declare(strict_types=1);

namespace Blobora\Modules\Caisse\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\Urgence;
use Blobora\Modules\Caisse\Domain\Montant;
use Blobora\Modules\Caisse\Infrastructure\EncaissementDepot;
use Blobora\Modules\Caisse\Infrastructure\ReferentielsCaisseDepot;
use Blobora\Modules\Caisse\Permissions;
use Blobora\Modules\Caisse\Service\ReglagesCaisse;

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
