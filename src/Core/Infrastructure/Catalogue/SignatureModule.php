<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Catalogue;

/**
 * Signature des fichiers d'un module tiers (ADR 0037) : `signature.json`, à la racine du module,
 * liste l'empreinte SHA-256 de **chaque fichier** du dossier et porte la signature Ed25519 de
 * cette liste par la clé de l'auteur. Un fichier ajouté, retiré ou modifié après la signature
 * rend la signature invalide.
 *
 * L'auteur signe avec `php bin/catalogue signer-module extensions/<id>` ; le portail vérifie
 * avec les clés des « auteurs de confiance » approuvées par l'administrateur.
 */
final class SignatureModule
{
    public const FICHIER = 'signature.json';
    public const FORMAT = 1;

    /**
     * Empreintes de tous les fichiers du dossier, sauf `signature.json`, triées par chemin.
     *
     * @return array<string, string> chemin relatif (séparateur /) => sha256
     */
    public static function empreintes(string $dossier): array
    {
        $racine = rtrim($dossier, '/\\');
        $empreintes = [];
        $parcours = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS));
        foreach ($parcours as $fichier) {
            if (!$fichier instanceof \SplFileInfo || !$fichier->isFile()) {
                continue;
            }
            $relatif = str_replace('\\', '/', substr($fichier->getPathname(), \strlen($racine) + 1));
            if (self::FICHIER === $relatif) {
                continue;
            }
            $empreintes[$relatif] = (string) hash_file('sha256', $fichier->getPathname());
        }
        ksort($empreintes, SORT_STRING);

        return $empreintes;
    }

    /**
     * Texte exact qui est signé.
     *
     * @param array<string, string> $empreintes
     */
    public static function charge(string $id, string $version, array $empreintes): string
    {
        ksort($empreintes, SORT_STRING);

        return json_encode(['format' => self::FORMAT, 'id' => $id, 'version' => $version, 'fichiers' => $empreintes], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Signe le dossier et renvoie le contenu de `signature.json`. */
    public static function signer(string $dossier, string $id, string $version, string $fichierCle, string $phrase): string
    {
        $empreintes = self::empreintes($dossier);
        $signature = SignatureCatalogue::signer(self::charge($id, $version, $empreintes), $fichierCle, $phrase);

        return json_encode([
            'format' => self::FORMAT,
            'id' => $id,
            'version' => $version,
            'cle_publique' => SignatureCatalogue::clePubliqueDuFichier($fichierCle),
            'fichiers' => $empreintes,
            'signature' => $signature,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * Vérifie la signature d'un dossier, sans se prononcer sur la confiance accordée à la clé.
     *
     * @return array{etat: 'absente'|'invalide'|'valide', cle_publique: ?string, raison: ?string}
     */
    public static function verifier(string $dossier, string $id, string $version): array
    {
        $chemin = rtrim($dossier, '/\\').'/'.self::FICHIER;
        if (!is_file($chemin)) {
            return ['etat' => 'absente', 'cle_publique' => null, 'raison' => null];
        }
        $donnees = json_decode((string) file_get_contents($chemin), true);
        if (!\is_array($donnees) || self::FORMAT !== ($donnees['format'] ?? null) || !\is_string($donnees['cle_publique'] ?? null)
            || !\is_string($donnees['signature'] ?? null) || !\is_array($donnees['fichiers'] ?? null)) {
            return ['etat' => 'invalide', 'cle_publique' => null, 'raison' => 'signature.json illisible'];
        }
        $cle = $donnees['cle_publique'];
        if (($donnees['id'] ?? null) !== $id || ($donnees['version'] ?? null) !== $version) {
            return ['etat' => 'invalide', 'cle_publique' => $cle, 'raison' => 'la signature porte sur un autre module ou une autre version'];
        }
        $empreintes = self::empreintes($dossier);
        if ($empreintes !== array_map('strval', $donnees['fichiers'])) {
            return ['etat' => 'invalide', 'cle_publique' => $cle, 'raison' => 'des fichiers ont été ajoutés, retirés ou modifiés depuis la signature'];
        }
        if (!SignatureCatalogue::verifier(self::charge($id, $version, $empreintes), $donnees['signature'], $cle)) {
            return ['etat' => 'invalide', 'cle_publique' => $cle, 'raison' => 'signature invalide'];
        }

        return ['etat' => 'valide', 'cle_publique' => $cle, 'raison' => null];
    }
}
