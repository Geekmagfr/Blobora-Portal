<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Catalogue;

/**
 * Signature des fichiers d'un module tiers (ADR 0037) : `signature.json`, à la racine du module,
 * liste l'empreinte SHA-256 de **chaque fichier** du dossier et porte la signature Ed25519 de
 * cette liste par la clé de l'auteur. Un fichier ajouté, retiré ou modifié après la signature
 * rend la signature invalide.
 *
 * L'auteur signe avec `php bin/catalogue signer-module extensions/<id>` ; le portail vérifie
 * avec les clés des « auteurs de confiance » approuvées par l'administrateur.
 *
 * **Revue** (ADR 0046) : la revue Blobora ajoute sa signature dans le champ facultatif `revues`,
 * sans toucher à celle de l'auteur ni au format (1). Elle porte sur les mêmes fichiers **et** sur la
 * clé de l'auteur. `signature.json` étant exclu des empreintes, la signature de l'auteur reste
 * valide ; un portail qui ne connaît pas les revues ignore ce champ.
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
     * Texte exact signé par la revue : les fichiers, la clé de l'auteur et la date de revue.
     *
     * @param array<string, string> $empreintes
     */
    public static function chargeRevue(string $id, string $version, array $empreintes, string $cleAuteur, string $revuLe): string
    {
        ksort($empreintes, SORT_STRING);

        return json_encode(['format' => self::FORMAT, 'type' => 'revue', 'id' => $id, 'version' => $version, 'fichiers' => $empreintes,
            'cle_auteur' => $cleAuteur, 'revu_le' => $revuLe], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Ajoute la signature de revue au `signature.json` d'un dossier dont la signature de l'auteur est
     * valide, et renvoie le nouveau contenu (format inchangé). Une revue plus ancienne de la même clé
     * est remplacée.
     *
     * @throws \RuntimeException signature de l'auteur absente ou invalide
     */
    public static function contresigner(string $dossier, string $id, string $version, string $fichierCle, string $phrase, string $revuLe): string
    {
        $auteur = self::verifier($dossier, $id, $version);
        if ('valide' !== $auteur['etat'] || null === $auteur['cle_publique']) {
            throw new \RuntimeException('Signature de l\'auteur '.('absente' === $auteur['etat'] ? 'absente' : 'invalide ('.$auteur['raison'].')').' : rien à contresigner.');
        }
        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $revuLe)) {
            throw new \RuntimeException('Date de revue attendue au format AAAA-MM-JJ.');
        }
        $cleRevue = SignatureCatalogue::clePubliqueDuFichier($fichierCle);
        if ($cleRevue === $auteur['cle_publique']) {
            throw new \RuntimeException('La clé de revue doit être différente de celle de l\'auteur.');
        }
        $donnees = (array) json_decode((string) file_get_contents(rtrim($dossier, '/\\').'/'.self::FICHIER), true);
        $revues = array_values(array_filter(
            \is_array($donnees['revues'] ?? null) ? $donnees['revues'] : [],
            static fn ($r): bool => \is_array($r) && ($r['cle_publique'] ?? null) !== $cleRevue,
        ));
        $revues[] = [
            'cle_publique' => $cleRevue,
            'revu_le' => $revuLe,
            'signature' => SignatureCatalogue::signer(self::chargeRevue($id, $version, self::empreintes($dossier), $auteur['cle_publique'], $revuLe), $fichierCle, $phrase),
        ];
        $donnees['revues'] = $revues;

        return json_encode($donnees, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * Revue valide d'un dossier pour la clé de revue donnée : la signature de l'auteur doit être
     * valide, et la revue porter sur ces fichiers et sur cette clé d'auteur.
     *
     * @return array{revu_le: string, cle_auteur: string}|null
     */
    public static function revue(string $dossier, string $id, string $version, string $cleRevue): ?array
    {
        $auteur = self::verifier($dossier, $id, $version);
        if ('valide' !== $auteur['etat'] || null === $auteur['cle_publique']) {
            return null;
        }
        $donnees = json_decode((string) @file_get_contents(rtrim($dossier, '/\\').'/'.self::FICHIER), true);
        $revues = \is_array($donnees) && \is_array($donnees['revues'] ?? null) ? $donnees['revues'] : [];
        $empreintes = self::empreintes($dossier);
        foreach ($revues as $revue) {
            if (!\is_array($revue) || ($revue['cle_publique'] ?? null) !== $cleRevue || !\is_string($revue['signature'] ?? null)
                || !\is_string($revue['revu_le'] ?? null) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $revue['revu_le'])) {
                continue;
            }
            if (SignatureCatalogue::verifier(self::chargeRevue($id, $version, $empreintes, $auteur['cle_publique'], $revue['revu_le']), $revue['signature'], $cleRevue)) {
                return ['revu_le' => $revue['revu_le'], 'cle_auteur' => $auteur['cle_publique']];
            }
        }

        return null;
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
