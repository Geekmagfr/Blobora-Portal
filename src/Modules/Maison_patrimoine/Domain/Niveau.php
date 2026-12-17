<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Niveau d'une pièce ou d'une zone de la maison. */
enum Niveau: string
{
    case SousSol = 'sous_sol';
    case RezDeChaussee = 'rez_de_chaussee';
    case Etage = 'etage';
    case Combles = 'combles';
    case Toiture = 'toiture';
    case Exterieur = 'exterieur';
}
