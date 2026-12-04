<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Catalogue;

use Blobora\Core\Infrastructure\Archive\ExtracteurArchive;
use Blobora\Core\Kernel\Module\ModuleRegistry;

/**
 * Publication par le mainteneur (docs/specifications/mises-a-jour.md §4.5), sur son poste :
 * ajoute à chaque archive produite par la CI son `signature.json` signé par la clé du projet,
 * reporte empreintes et tailles dans le catalogue, vérifie la compatibilité des modules avec
 * le noyau publié, puis renouvelle les dates du catalogue (à signer ensuite).
 */
final class PublicationArchives
{
    public function __construct(private readonly ExtracteurArchive $extracteur = new ExtracteurArchive())
    {
    }

    /**
     * Signe une archive sur place.
     *
     * @return array{id: string, version: string, sha256: string, taille: int}
     */
    public function signerArchive(string $archive, string $fichierCle, string $phrase): array
    {
        $travail = sys_get_temp_dir().'/blobora-publication-'.bin2hex(random_bytes(6));
        mkdir($travail, 0o700);
        try {
            $dossier = $this->extracteur->extraire($archive, $travail);
            [$id, $version] = self::identite($dossier);
            $manifeste = json_decode((string) @file_get_contents($dossier.'/module.json'), true);
            if (\is_array($manifeste) && false === ($manifeste['distribue'] ?? true)) {
                throw new \RuntimeException(basename($archive).' : le module '.$id.' n\'est pas distribué (« distribue »: false) ; il ne se publie pas.');
            }
            file_put_contents($dossier.'/'.SignatureModule::FICHIER, SignatureModule::signer($dossier, $id, $version, $fichierCle, $phrase));
            $verification = SignatureModule::verifier($dossier, $id, $version);
            if ('valide' !== $verification['etat']) {
                throw new \RuntimeException(basename($archive).' : signature non vérifiable ('.($verification['raison'] ?? $verification['etat']).').');
            }
            self::compresser($dossier, $archive);
        } finally {
            self::supprimer($travail);
        }

        return ['id' => $id, 'version' => $version, 'sha256' => (string) hash_file('sha256', $archive), 'taille' => (int) filesize($archive)];
    }

    /**
     * Reporte empreintes et tailles dans le catalogue et contrôle la publication.
     *
     * @param array<string, array{id: string, version: string, sha256: string, taille: int}> $archives nom du fichier => identité signée
     *
     * @return string catalogue renouvelé, prêt à signer
     */
    public function completerCatalogue(string $contenu, array $archives, \DateTimeImmutable $maintenant): string
    {
        $catalogue = json_decode($contenu, true, 64, JSON_THROW_ON_ERROR);
        if (!\is_array($catalogue) || !\is_array($catalogue['composants'] ?? null)) {
            throw new \InvalidArgumentException('Catalogue illisible : « composants » absent.');
        }
        $erreurs = [];
        foreach ($catalogue['composants'] as $id => &$entree) {
            if (!\is_array($entree)) {
                continue;
            }
            $nom = \is_string($entree['archive'] ?? null) ? basename(parse_url($entree['archive'], \PHP_URL_PATH) ?: '') : null;
            if (null === $nom || !isset($archives[$nom])) {
                $erreurs[] = sprintf('%s : archive %s absente du dossier', $id, $nom ?? '(non déclarée)');
                continue;
            }
            $info = $archives[$nom];
            if ($info['id'] !== $id || $info['version'] !== ($entree['version'] ?? null)) {
                $erreurs[] = sprintf('%s : l\'archive %s contient %s %s', $id, $nom, $info['id'], $info['version']);
                continue;
            }
            $entree['sha256'] = $info['sha256'];
            $entree['taille'] = $info['taille'];
        }
        unset($entree);

        $noyau = \is_array($catalogue['composants']['core'] ?? null) ? (string) ($catalogue['composants']['core']['version'] ?? '') : '';
        foreach ($catalogue['composants'] as $id => $entree) {
            if ('core' === $id || !\is_array($entree) || !\is_string($entree['noyau'] ?? null)) {
                continue;
            }
            if ('' === $noyau || !ModuleRegistry::satisfait($noyau, $entree['noyau'])) {
                $erreurs[] = sprintf('%s %s demande le portail %s : incompatible avec le portail %s publié ; publiez une nouvelle version de ce module', $id, (string) ($entree['version'] ?? '?'), $entree['noyau'], '' === $noyau ? '(absent)' : $noyau);
            }
        }
        if ([] !== $erreurs) {
            throw new \RuntimeException("Publication refusée :\n  - ".implode("\n  - ", $erreurs));
        }

        return GenerateurCatalogue::renouveler(GenerateurCatalogue::encoder($catalogue), $maintenant);
    }

    /**
     * Identifiant et version du composant extrait : noyau (src/Core/noyau.json) ou module (module.json).
     *
     * @return array{0: string, 1: string}
     */
    public static function identite(string $dossier): array
    {
        foreach ([$dossier.'/src/Core/noyau.json', $dossier.'/module.json'] as $fichier) {
            $manifeste = is_file($fichier) ? json_decode((string) file_get_contents($fichier), true) : null;
            if (\is_array($manifeste) && \is_string($manifeste['id'] ?? null) && \is_string($manifeste['version'] ?? null)) {
                return [$manifeste['id'], $manifeste['version']];
            }
        }
        throw new \RuntimeException(basename($dossier).' : ni src/Core/noyau.json ni module.json.');
    }

    /** Recompresse un dossier (et son nom comme dossier racine), entrées triées, dates fixes : archive reproductible. */
    public static function compresser(string $dossier, string $archive): void
    {
        $racine = basename($dossier);
        $fichiers = array_keys(SignatureModule::empreintes($dossier));
        $fichiers[] = SignatureModule::FICHIER;
        sort($fichiers, \SORT_STRING);
        $temporaire = $archive.'.tmp';
        @unlink($temporaire);
        $zip = new \ZipArchive();
        if (true !== $zip->open($temporaire, \ZipArchive::CREATE | \ZipArchive::EXCL)) {
            throw new \RuntimeException('Impossible de créer '.$temporaire);
        }
        foreach (array_unique($fichiers) as $relatif) {
            if (!is_file($dossier.'/'.$relatif)) {
                continue;
            }
            $nom = $racine.'/'.$relatif;
            $zip->addFile($dossier.'/'.$relatif, $nom);
            $zip->setMtimeName($nom, 315532800); // 01/01/1980 : dates fixes, empreinte stable
        }
        $zip->close();
        if (!rename($temporaire, $archive)) {
            throw new \RuntimeException('Impossible de remplacer '.$archive);
        }
    }

    private static function supprimer(string $chemin): void
    {
        if (!is_dir($chemin)) {
            @unlink($chemin);

            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($chemin, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $element) {
            $element instanceof \SplFileInfo && $element->isDir() ? @rmdir($element->getPathname()) : @unlink((string) $element);
        }
        @rmdir($chemin);
    }
}
