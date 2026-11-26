<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Http;

/**
 * En environnement de test seulement : les requêtes sortantes sont écrites
 * dans un fichier (une ligne JSON par requête) au lieu de partir sur le réseau.
 */
final class ClientHttpEnregistre implements ClientHttpInterface
{
    public function __construct(private readonly string $fichier)
    {
    }

    public function posterFormulaire(string $url, array $champs, int $delaiSecondes = 5): int
    {
        file_put_contents($this->fichier, json_encode(['url' => $url, 'champs' => $champs], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

        return 200;
    }

    /** Statut simulé : 201, ou le contenu du fichier « <fichier>.statut » pour essayer les échecs. */
    public function posterJson(string $url, array $corps, array $entetes = [], int $delaiSecondes = 5): int
    {
        file_put_contents($this->fichier, json_encode(['url' => $url, 'json' => $corps, 'entetes' => $entetes], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
        $statut = is_file($this->fichier.'.statut') ? (int) file_get_contents($this->fichier.'.statut') : 201;

        return $statut;
    }
}
