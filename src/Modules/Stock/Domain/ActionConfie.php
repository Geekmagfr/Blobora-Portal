<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/** Actions qui font avancer un objet confié dans son cycle (voir EtapeConfie). */
enum ActionConfie: string
{
    case Commencer = 'commencer';
    case Terminer = 'terminer';
    case Rendre = 'rendre';
    case NouveauDepot = 'nouveau-depot';
}
