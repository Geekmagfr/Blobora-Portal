<?php

declare(strict_types=1);

namespace Rustine\Parrainage\Http;

use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Traducteur;

final class Accueil
{
    public function __construct(private readonly Traducteur $traducteur)
    {
    }

    public function afficher(Request $requete): Response
    {
        return Response::texte($this->traducteur->t('parrainage.accueil.bienvenue'));
    }
}
