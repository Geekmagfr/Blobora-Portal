<?php

declare(strict_types=1);

namespace PortailAsso\Core\Install;

enum StatutEtape: string
{
    case Faite = 'faite';
    /** Réalisée lors d'une tentative précédente : non rejouée. */
    case DejaFaite = 'deja_faite';
    case SansObjet = 'sans_objet';
    case Echec = 'echec';
    case NonAtteinte = 'non_atteinte';
}
