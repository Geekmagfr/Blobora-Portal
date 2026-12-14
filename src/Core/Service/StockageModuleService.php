<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

/** API commune des modules pour conserver des fichiers autres que les photos. */
final class StockageModuleService
{
    private readonly string $racine;
    private readonly string $uploads;

    public function __construct(string $racineInstallation)
    {
        $this->racine = rtrim($racineInstallation, '/');
        $this->uploads = $this->racine.'/var/uploads';
    }

    /**
     * Enregistre un upload et renvoie son chemin relatif sous var/uploads.
     *
     * @param array<string, mixed> $upload
     */
    public function enregistrer(array $upload, string $moduleId, string $sousDossier, string $extension, int $tailleMaximum): string
    {
        $erreur = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        $source = is_string($upload['tmp_name'] ?? null) ? $upload['tmp_name'] : '';
        $taille = (int) ($upload['size'] ?? 0);
        if (UPLOAD_ERR_OK !== $erreur || '' === $source || !is_uploaded_file($source)) {
            throw new \InvalidArgumentException('Le fichier envoyé est invalide.');
        }
        if ($taille < 1 || $taille > $tailleMaximum) {
            throw new \InvalidArgumentException('La taille du fichier envoyé dépasse la limite autorisée.');
        }
        $dossier = $this->dossier($moduleId, $sousDossier, true);
        $id = self::uuid();
        $relatif = $this->segments($moduleId, $sousDossier).'/'.$id.'.'.$this->extension($extension);
        $destination = $dossier.'/'.$id.'.'.$this->extension($extension);
        if (!move_uploaded_file($source, $destination)) {
            throw new \RuntimeException('Impossible d’enregistrer le fichier envoyé dans var/uploads.');
        }

        return $relatif;
    }

    /** Chemin réel d'un fichier détenu par le module, ou null s'il est absent ou hors du stockage. */
    public function chemin(string $moduleId, string $cheminRelatif): ?string
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{1,29}$/', $moduleId)
            || !str_starts_with($cheminRelatif, $moduleId.'/')
            || str_starts_with($cheminRelatif, '/') || str_contains($cheminRelatif, '\\') || str_contains($cheminRelatif, '..')) {
            return null;
        }
        $chemin = realpath($this->uploads.'/'.$cheminRelatif);
        $uploads = realpath($this->uploads);
        $racine = realpath($this->racine);
        $statRacine = false === $racine ? false : @stat($racine);
        $statFichier = false === $chemin ? false : @stat($chemin);
        if (false === $chemin || false === $uploads || false === $racine || !str_starts_with($chemin, $uploads.'/')
            || false === $statRacine || false === $statFichier || $statRacine['dev'] !== $statFichier['dev']) {
            return null;
        }

        return $chemin;
    }

    /** Dossier du module sur le stockage local ; le crée si demandé. */
    public function dossier(string $moduleId, string $sousDossier, bool $creer = false): ?string
    {
        $relatif = $this->segments($moduleId, $sousDossier);
        $niveaux = [$this->racine.'/var', $this->uploads, $this->uploads.'/'.$moduleId];
        $parent = $this->uploads.'/'.$moduleId;
        foreach (explode('/', $sousDossier) as $segment) {
            $parent .= '/'.$segment;
            $niveaux[] = $parent;
        }
        if ($creer) {
            foreach ($niveaux as $niveau) {
                if (is_link($niveau)) {
                    throw new \RuntimeException('Les liens symboliques sont interdits dans var/uploads.');
                }
                if (!is_dir($niveau) && !@mkdir($niveau, 0770) && !is_dir($niveau)) {
                    throw new \RuntimeException('Impossible de créer un dossier sous var/uploads.');
                }
            }
        }
        $chemin = realpath($this->uploads.'/'.$relatif);
        $uploads = realpath($this->uploads);
        $racine = realpath($this->racine);
        $deviceRacine = false === $racine ? false : @stat($racine);
        $deviceChemin = false === $chemin ? false : @stat($chemin);
        if (false === $chemin || false === $uploads || false === $racine || $uploads !== $racine.'/var/uploads' || $chemin !== $uploads.'/'.$relatif
            || false === $deviceRacine || false === $deviceChemin || $deviceRacine['dev'] !== $deviceChemin['dev']) {
            if ($creer) {
                throw new \RuntimeException('Le stockage doit rester sous var/uploads et sur le système de fichiers de l’installation Portal.');
            }

            return null;
        }

        return $chemin;
    }

    public function supprimer(string $moduleId, string $cheminRelatif): void
    {
        $chemin = $this->chemin($moduleId, $cheminRelatif);
        if (null !== $chemin) {
            @unlink($chemin);
        }
    }

    private function segments(string $moduleId, string $sousDossier): string
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{1,29}$/', $moduleId)) {
            throw new \InvalidArgumentException('Identifiant de module invalide pour le stockage.');
        }
        $segments = explode('/', $sousDossier);
        foreach ($segments as $segment) {
            if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,49}$/', $segment)) {
                throw new \InvalidArgumentException('Sous-dossier de stockage invalide.');
            }
        }

        return $moduleId.'/'.implode('/', $segments);
    }

    private function extension(string $extension): string
    {
        if (1 !== preg_match('/^[a-z0-9]{1,8}$/', $extension)) {
            throw new \InvalidArgumentException('Extension de fichier invalide.');
        }

        return $extension;
    }

    private static function uuid(): string
    {
        $octets = random_bytes(16);
        $octets[6] = chr((ord($octets[6]) & 0x0F) | 0x40);
        $octets[8] = chr((ord($octets[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($octets), 4));
    }
}
