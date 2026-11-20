<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Kernel\Traducteur;

/** Les deux cibles de champs personnalisés du module, partagées par le conteneur. */
final class CiblesChampsStock
{
    private readonly CibleChampsStock $objets;

    private readonly CibleChampsStock $articles;

    public function __construct(Connexion $connexion, Traducteur $traducteur, FamilleDepot $familles, CategorieDepot $categories, LieuDepot $lieux)
    {
        $this->objets = CibleChampsStock::objets($connexion, $traducteur, $familles, $categories, $lieux);
        $this->articles = CibleChampsStock::articles($connexion, $traducteur, $lieux);
    }

    public function objets(): CibleChampsStock
    {
        return $this->objets;
    }

    public function articles(): CibleChampsStock
    {
        return $this->articles;
    }
}
