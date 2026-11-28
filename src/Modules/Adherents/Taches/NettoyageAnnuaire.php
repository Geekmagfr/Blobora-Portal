<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Taches;

use PortailAsso\Core\Taches\TacheInterface;
use PortailAsso\Modules\Adherents\Infrastructure\AnnuaireDepot;
use PortailAsso\Modules\Adherents\Service\GestionAnnuaire;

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

    public function intervalle(): int
    {
        return 3600;
    }

    public function executer(): string
    {
        $ids = $this->annuaire->anonymises();
        foreach ($ids as $id) {
            $this->gestion->retirer($id, null, 'retrait_anonymisation');
        }

        return sprintf('%d fiche(s) d\'annuaire de personnes anonymisées effacée(s).', \count($ids));
    }
}
