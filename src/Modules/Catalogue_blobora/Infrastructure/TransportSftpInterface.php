<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Infrastructure;

use Blobora\Modules\Catalogue_blobora\Service\EchecPublication;

/**
 * Dépôt des fichiers du catalogue sur le serveur maître (catalogue-blobora.md §4.4, étape 6) :
 * chaque fichier est envoyé sous un nom temporaire, puis renommé à sa place, dans l'ordre donné.
 */
interface TransportSftpInterface
{
    /**
     * @param array<string, string> $fichiers nom distant => chemin local, dans l'ordre des renommages
     * @param array{hote: string, port: int, utilisateur: string, dossier: string, cle_hote: string} $acces
     * @param string $cleSsh clé privée SSH (contenu)
     * @param string|null $phrase phrase de la clé SSH, si elle en a une
     *
     * @throws EchecPublication
     */
    public function deposer(array $fichiers, array $acces, string $cleSsh, ?string $phrase): void;

    /**
     * Teste la connexion : clé du serveur, clé SSH et accès au dossier du catalogue (liste ses fichiers).
     * Rien n'est écrit sur le serveur.
     *
     * @param array{hote: string, port: int, utilisateur: string, dossier: string, cle_hote: string} $acces
     *
     * @return list<string> noms des fichiers du dossier
     *
     * @throws EchecPublication
     */
    public function tester(array $acces, string $cleSsh, ?string $phrase): array;
}
