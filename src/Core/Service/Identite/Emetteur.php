<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Identite;

use PortailAsso\Core\Kernel\Config;
use PortailAsso\Core\Kernel\Environnement;
use PortailAsso\Core\Kernel\Http\Request;

/**
 * Identité publique du fournisseur (« iss ») : l'adresse du portail réglée à
 * l'installation (`app.url`), à défaut l'origine de la requête. Le fournisseur
 * exige le HTTPS en production (SPECIFICATION.md §17.1).
 */
final class Emetteur
{
    /** Origine de la requête en cours (mémorisée par le noyau), quand app.url n'est pas réglée. */
    private string $origine = '';

    public function __construct(private readonly Config $config)
    {
    }

    public function surRequete(Request $requete): void
    {
        $this->origine = $requete->origine();
    }

    public function adresse(?Request $requete = null): string
    {
        $url = rtrim($this->config->chaine('app.url'), '/');
        if ('' !== $url) {
            return $url;
        }

        return null !== $requete ? $requete->origine() : $this->origine;
    }

    public function disponible(Request $requete): bool
    {
        return Environnement::Production !== $this->config->environnement()
            || str_starts_with($this->adresse($requete), 'https://');
    }

    /** Adresses de retour en HTTP admises seulement hors production (essais locaux). */
    public function httpAutorise(): bool
    {
        return Environnement::Production !== $this->config->environnement();
    }
}
