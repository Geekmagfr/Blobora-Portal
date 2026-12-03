<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Archive;

/**
 * Extraction prudente d'une archive .zip de composant (docs/specifications/mises-a-jour.md §12.3) :
 * un seul dossier racine, aucun chemin absolu, aucun « .. », aucun lien symbolique, aucun caractère
 * de contrôle, taille décompressée et nombre de fichiers bornés (contre les « bombes zip »).
 * Tout est contrôlé avant d'écrire le moindre fichier ; rien n'est exécuté.
 *
 * Utilisée par `bin/catalogue publier` (poste du mainteneur) et, à partir de la phase 50, par la
 * mise à jour depuis l'interface (zone de préparation var/mises-a-jour/).
 */
final class ExtracteurArchive
{
    public const NOMBRE_MAX = 20000;
    public const TAILLE_MAX = 200 * 1024 * 1024;

    public function __construct(
        private readonly int $nombreMax = self::NOMBRE_MAX,
        private readonly int $tailleMax = self::TAILLE_MAX,
    ) {
    }

    /**
     * Nom de l'unique dossier racine, après contrôle de toutes les entrées.
     *
     * @throws ArchiveRefusee
     */
    public function controler(string $archive): string
    {
        $zip = $this->ouvrir($archive);
        try {
            return $this->racine($zip);
        } finally {
            $zip->close();
        }
    }

    /**
     * Extrait l'archive dans $destination (qui doit exister et être vide) et renvoie le chemin
     * du dossier racine extrait.
     *
     * @throws ArchiveRefusee
     */
    public function extraire(string $archive, string $destination): string
    {
        if (!is_dir($destination) || [] !== array_diff(scandir($destination) ?: [], ['.', '..'])) {
            throw new ArchiveRefusee('Le dossier de destination doit exister et être vide : '.$destination);
        }
        $zip = $this->ouvrir($archive);
        try {
            $racine = $this->racine($zip);
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $nom = (string) $zip->getNameIndex($i);
                $chemin = $destination.'/'.$nom;
                if (str_ends_with($nom, '/')) {
                    if (!is_dir($chemin) && !mkdir($chemin, 0o755, true) && !is_dir($chemin)) {
                        throw new ArchiveRefusee('Impossible de créer '.$chemin);
                    }
                    continue;
                }
                $dossier = \dirname($chemin);
                if (!is_dir($dossier) && !mkdir($dossier, 0o755, true) && !is_dir($dossier)) {
                    throw new ArchiveRefusee('Impossible de créer '.$dossier);
                }
                $flux = $zip->getStream($nom);
                if (false === $flux) {
                    throw new ArchiveRefusee('Entrée illisible : '.$nom);
                }
                $sortie = fopen($chemin, 'xb');
                if (false === $sortie) {
                    fclose($flux);
                    throw new ArchiveRefusee('Impossible d\'écrire '.$chemin);
                }
                stream_copy_to_stream($flux, $sortie);
                fclose($flux);
                fclose($sortie);
            }

            return $destination.'/'.$racine;
        } finally {
            $zip->close();
        }
    }

    private function ouvrir(string $archive): \ZipArchive
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new ArchiveRefusee('L\'extension PHP « zip » est nécessaire.');
        }
        $zip = new \ZipArchive();
        if (true !== $zip->open($archive, \ZipArchive::RDONLY)) {
            throw new ArchiveRefusee('Ce fichier n\'est pas une archive .zip lisible : '.basename($archive));
        }

        return $zip;
    }

    private function racine(\ZipArchive $zip): string
    {
        if (0 === $zip->numFiles) {
            throw new ArchiveRefusee('L\'archive est vide.');
        }
        if ($zip->numFiles > $this->nombreMax) {
            throw new ArchiveRefusee(sprintf('L\'archive contient trop de fichiers (%d, %d au plus).', $zip->numFiles, $this->nombreMax));
        }
        $racines = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $stat = $zip->statIndex($i);
            if (false === $stat) {
                throw new ArchiveRefusee('Entrée illisible dans l\'archive.');
            }
            $nom = $stat['name'];
            if ('' === $nom || str_starts_with($nom, '/') || str_contains($nom, '\\') || 1 === preg_match('/^[A-Za-z]:/', $nom)
                || 1 === preg_match('/[\x00-\x1F\x7F]/', $nom)) {
                throw new ArchiveRefusee('Chemin refusé dans l\'archive : '.$this->afficher($nom));
            }
            foreach (explode('/', rtrim($nom, '/')) as $segment) {
                if ('' === $segment || '.' === $segment || '..' === $segment) {
                    throw new ArchiveRefusee('Chemin refusé dans l\'archive : '.$this->afficher($nom));
                }
            }
            $systeme = 0;
            $attributs = 0;
            if ($zip->getExternalAttributesIndex($i, $systeme, $attributs) && \ZipArchive::OPSYS_UNIX === $systeme
                && 0o120000 === (($attributs >> 16) & 0o170000)) {
                throw new ArchiveRefusee('Lien symbolique refusé dans l\'archive : '.$this->afficher($nom));
            }
            $total += (int) $stat['size'];
            if ($total > $this->tailleMax) {
                throw new ArchiveRefusee(sprintf('L\'archive décompressée dépasse %d Mo.', intdiv($this->tailleMax, 1024 * 1024)));
            }
            $racines[explode('/', $nom)[0]] = true;
            if (!str_contains($nom, '/')) {
                throw new ArchiveRefusee('Fichier hors du dossier racine : '.$this->afficher($nom));
            }
        }
        if (1 !== \count($racines)) {
            throw new ArchiveRefusee('L\'archive doit contenir un seul dossier racine.');
        }

        return (string) array_key_first($racines);
    }

    private function afficher(string $nom): string
    {
        return mb_substr((string) preg_replace('/[\x00-\x1F\x7F]/', '?', $nom), 0, 120);
    }
}
