<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Taches;

use PortailAsso\Core\Taches\RapportTache;
use PortailAsso\Core\Taches\TacheInterface;
use PortailAsso\Modules\Caisse\Paheko\PasserellePaheko;

/** Réémet vers Paheko les écritures restées sans réponse (Paheko arrêté plus de 24 h…). */
final class RattrapageEnvois implements TacheInterface
{
    public function __construct(private readonly PasserellePaheko $passerelle)
    {
    }

    public function nom(): string
    {
        return 'caisse.rattrapage_envois';
    }

    public function libelle(): string
    {
        return 'caisse.taches.rattrapage_envois';
    }

    public function icone(): string
    {
        return '💶';
    }

    public function intervalle(): int
    {
        return 3600;
    }

    public function executer(): RapportTache
    {
        return new RapportTache(RapportTache::nombre($this->passerelle->rattraper(), 'Aucune écriture en attente.', '1 écriture renvoyée vers Paheko.', '%d écritures renvoyées vers Paheko.'));
    }
}
