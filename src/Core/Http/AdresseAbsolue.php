<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http;

use PortailAsso\Core\Kernel\Config;
use PortailAsso\Core\Kernel\Http\Request;

/**
 * Adresse complète d'une page, pour un QR code ou un lien partagé : l'adresse du
 * portail configurée (`app.url`), à défaut celle de la requête.
 */
final class AdresseAbsolue
{
    public function __construct(private readonly Config $config)
    {
    }

    public function pour(Request $requete, string $chemin): string
    {
        $base = rtrim($this->config->chaine('app.url'), '/');
        if (1 !== preg_match('#^https?://#', $base)) {
            $base = $requete->origine();
        }

        return $base.'/'.ltrim($chemin, '/');
    }
}
