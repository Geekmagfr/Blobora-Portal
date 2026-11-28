<?php

declare(strict_types=1);

namespace Blobora\Modules\Adherents\Taches;

use Blobora\Core\Taches\RapportTache;
use Blobora\Core\Taches\TacheInterface;
use Blobora\Modules\Adherents\Infrastructure\AnnuaireDepot;
use Blobora\Modules\Adherents\Service\GestionAnnuaire;

/**
 * Une personne anonymisée disparaît aussitôt de l'annuaire (la liste l'exclut) ;
 * cette tâche efface ensuite sa fiche et sa photo d'annuaire (§5.1, PRIVACY.md).
 */
final class NettoyageAnnuaire implements TacheInterface
{
    public function __construct(private readonly AnnuaireDepot $annuaire, private readonly GestionAnnuaire $gestion)
    {
    }

    public function nom(): string
    {
        return 'adherents.nettoyage_annuaire';
    }

    public function libelle(): string
    {
        return 'adherents.taches.nettoyage_annuaire';
    }

    public function icone(): string
    {
        return '🪪';
    }

    public function intervalle(): int
    {
        return 3600;
    }

    public function executer(): RapportTache
    {
        $ids = $this->annuaire->anonymises();
        foreach ($ids as $id) {
            $this->gestion->retirer($id, null, 'retrait_anonymisation');
        }

        return new RapportTache(RapportTache::nombre(\count($ids), 'Aucune fiche à retirer.', '1 fiche de personne anonymisée retirée de l\'annuaire.', '%d fiches de personnes anonymisées retirées de l\'annuaire.'));
    }
}
