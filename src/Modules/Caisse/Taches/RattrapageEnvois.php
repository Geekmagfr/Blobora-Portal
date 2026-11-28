<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Taches;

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

    public function intervalle(): int
    {
        return 3600;
    }

    public function executer(): string
    {
        return sprintf('%d écriture(s) réémise(s) vers Paheko.', $this->passerelle->rattraper());
    }
}
