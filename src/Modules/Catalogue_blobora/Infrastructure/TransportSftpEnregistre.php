<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Infrastructure;

use Blobora\Modules\Catalogue_blobora\Service\EchecPublication;

/**
 * En mode d'exécution `test` seulement : rien ne part. Chaque dépôt est tracé dans un fichier (une
 * ligne JSON, sans secret) et les fichiers sont copiés dans un dossier, comme sur le serveur maître.
 */
final class TransportSftpEnregistre implements TransportSftpInterface
{
    /** Erreur à simuler au prochain dépôt (clé de traduction), puis remise à null. */
    public static ?string $echec = null;

    public function __construct(private readonly string $trace, private readonly string $dossier)
    {
    }

    public function deposer(array $fichiers, array $acces, string $cleSsh, ?string $phrase): void
    {
        file_put_contents($this->trace, json_encode([
            'hote' => $acces['hote'], 'port' => $acces['port'], 'utilisateur' => $acces['utilisateur'], 'dossier' => $acces['dossier'],
            'fichiers' => array_keys($fichiers), 'cle_protegee' => null !== $phrase,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
        if (null !== self::$echec) {
            $cle = self::$echec;
            self::$echec = null;
            throw new EchecPublication($cle, ['detail' => 'simulé']);
        }
        if (!is_dir($this->dossier)) {
            mkdir($this->dossier, 0o777, true);
        }
        foreach ($fichiers as $nom => $local) {
            copy($local, $this->dossier.'/'.$nom);
        }
    }

    public function tester(array $acces, string $cleSsh, ?string $phrase): array
    {
        file_put_contents($this->trace, json_encode(['test' => true, 'hote' => $acces['hote'], 'dossier' => $acces['dossier']],
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
        if (null !== self::$echec) {
            $cle = self::$echec;
            self::$echec = null;
            throw new EchecPublication($cle, ['detail' => 'simulé']);
        }

        return array_values(array_map('basename', glob($this->dossier.'/*') ?: []));
    }
}
