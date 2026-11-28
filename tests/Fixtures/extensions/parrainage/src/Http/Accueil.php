<?php

declare(strict_types=1);

namespace Rustine\Parrainage\Http;

use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Traducteur;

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
