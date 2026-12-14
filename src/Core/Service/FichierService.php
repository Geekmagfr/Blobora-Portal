<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Fichier\Fichier;
use Blobora\Core\Domain\Fichier\FichierRefuse;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Kernel\LimitesEnvoi;
use Psr\Log\LoggerInterface;

/**
 * Téléversement des images (SECURITY.md §6, ACCEPTANCE_TESTS 4.5 à 4.8).
 *
 * - Type vérifié sur le contenu (finfo), jamais sur l'extension ni le navigateur ;
 *   liste blanche JPEG, PNG, WebP.
 * - Image décodée puis **ré-encodée** par GD : toute charge cachée et toutes les
 *   métadonnées (EXIF, dont la position GPS) disparaissent. L'orientation EXIF est
 *   appliquée avant, pour que la photo d'un téléphone reste à l'endroit.
 * - Redimensionnement à 1600 px au plus (côté le plus long), miniature de 320 px.
 * - Nom de stockage aléatoire (UUID) dans var/uploads/<module>/AAAA/MM/, hors racine web ;
 *   servi par /media/{uuid} qui applique les droits.
 * - nb_references compte les usages ; un fichier n'est effacé que s'il vaut 0.
 */
final class FichierService
{
    /** @var array<string, string> type MIME accepté => extension */
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** Protection contre les « bombes de décompression ». */
    public const PIXELS_MAXIMUM = 40_000_000;

    public const MINIATURE = 320;

    private readonly string $dossier;

    public function __construct(
        private readonly Connexion $connexion,
        private readonly ParametreDepot $parametres,
        private readonly LoggerInterface $logger,
        string $dossierUploads,
        private readonly string $racineInstallation,
    ) {
        $this->dossier = rtrim($dossierUploads, '/');
    }

    /**
     * Fichier reçu d'un formulaire (une entrée de $_FILES).
     *
     * @param array<string, mixed> $televersement
     *
     * @throws FichierRefuse
     */
    public function depuisTeleversement(array $televersement, ?Utilisateur $auteur, string $moduleId, bool $public = false, bool $verifierOrigine = true): Fichier
    {
        $erreur = (int) ($televersement['error'] ?? UPLOAD_ERR_NO_FILE);
        if (UPLOAD_ERR_INI_SIZE === $erreur || UPLOAD_ERR_FORM_SIZE === $erreur) {
            throw new FichierRefuse('core.fichiers.erreurs.taille', ['maximum' => $this->tailleMaximumMo()]);
        }
        if (UPLOAD_ERR_NO_FILE === $erreur) {
            throw new FichierRefuse('core.fichiers.erreurs.absent');
        }
        $temporaire = \is_string($televersement['tmp_name'] ?? null) ? $televersement['tmp_name'] : '';
        if (UPLOAD_ERR_OK !== $erreur || '' === $temporaire || ($verifierOrigine && !is_uploaded_file($temporaire))) {
            throw new FichierRefuse('core.fichiers.erreurs.envoi');
        }

        return $this->depuisChemin($temporaire, $auteur, $moduleId, $public);
    }

    /**
     * @throws FichierRefuse
     */
    public function depuisChemin(string $source, ?Utilisateur $auteur, string $moduleId, bool $public = false): Fichier
    {
        $moduleId = self::moduleIdValide($moduleId);
        $taille = (int) @filesize($source);
        if ($taille <= 0) {
            throw new FichierRefuse('core.fichiers.erreurs.envoi');
        }
        if ($taille > $this->tailleMaximumMo() * 1024 * 1024) {
            throw new FichierRefuse('core.fichiers.erreurs.taille', ['maximum' => $this->tailleMaximumMo()]);
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($source);
        if (!isset(self::TYPES[$mime])) {
            throw new FichierRefuse('core.fichiers.erreurs.type');
        }
        $dimensions = @getimagesize($source);
        if (false === $dimensions || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw new FichierRefuse('core.fichiers.erreurs.illisible');
        }
        if ($dimensions[0] * $dimensions[1] > self::PIXELS_MAXIMUM) {
            throw new FichierRefuse('core.fichiers.erreurs.dimensions');
        }

        $image = $this->charger($source, $mime);
        $image = $this->redresser($image, $source, $mime);
        $transparence = 'image/png' === $mime;
        $largeurMax = max(320, (int) $this->parametres->lire('images.largeur_max', 1600));

        $uuid = self::uuid();
        $sousDossier = gmdate('Y/m');
        $extension = $transparence ? 'png' : 'jpg';
        $relatif = $moduleId.'/'.$sousDossier.'/'.$uuid.'.'.$extension;
        $relatifMiniature = $moduleId.'/'.$sousDossier.'/'.$uuid.'_min.'.$extension;
        $this->creerDossiers($moduleId, $sousDossier);

        $principale = self::redimensionner($image, $largeurMax);
        $miniature = self::redimensionner($image, self::MINIATURE);
        try {
            self::enregistrer($principale, $this->dossier.'/'.$relatif, $transparence);
            self::enregistrer($miniature, $this->dossier.'/'.$relatifMiniature, $transparence);
            $largeur = imagesx($principale);
            $hauteur = imagesy($principale);
            $contenuTaille = (int) filesize($this->dossier.'/'.$relatif);
            $sha256 = (string) hash_file('sha256', $this->dossier.'/'.$relatif);
            $this->connexion->pdo()->prepare(
                'INSERT INTO fichiers (uuid, chemin, chemin_miniature, type_mime, taille_octets, largeur, hauteur, sha256, nb_references, public, televerse_par) '
                .'VALUES (:uuid, :chemin, :miniature, :mime, :taille, :largeur, :hauteur, :sha, 0, :public, :par)',
            )->execute([
                'uuid' => $uuid,
                'chemin' => $relatif,
                'miniature' => $relatifMiniature,
                'mime' => $transparence ? 'image/png' : 'image/jpeg',
                'taille' => $contenuTaille,
                'largeur' => $largeur,
                'hauteur' => $hauteur,
                'sha' => $sha256,
                'public' => $public ? 1 : 0,
                'par' => $auteur?->id,
            ]);
        } catch (\Throwable $e) {
            @unlink($this->dossier.'/'.$relatif);
            @unlink($this->dossier.'/'.$relatifMiniature);
            throw $e;
        }
        $this->logger->info('Image {uuid} enregistrée ({largeur}×{hauteur}, {taille} octets).', ['uuid' => $uuid, 'largeur' => $largeur, 'hauteur' => $hauteur, 'taille' => $contenuTaille]);

        return $this->parUuid($uuid) ?? throw new \LogicException('Fichier introuvable après insertion.');
    }

    public function parUuid(string $uuid): ?Fichier
    {
        if (1 !== preg_match('/^[a-f0-9-]{36}$/', $uuid)) {
            return null;
        }
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM fichiers WHERE uuid = :uuid');
        $requete->execute(['uuid' => $uuid]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::hydrater($ligne) : null;
    }

    public function referencer(Fichier $fichier): void
    {
        $this->connexion->pdo()->prepare('UPDATE fichiers SET nb_references = nb_references + 1 WHERE id = :id')->execute(['id' => $fichier->id]);
    }

    public function dereferencer(Fichier $fichier): void
    {
        $this->connexion->pdo()->prepare('UPDATE fichiers SET nb_references = GREATEST(nb_references, 1) - 1 WHERE id = :id')->execute(['id' => $fichier->id]);
    }

    /**
     * Efface le fichier (base et disque) s'il n'est plus référencé.
     *
     * @throws \LogicException s'il est encore utilisé
     */
    public function supprimer(Fichier $fichier): void
    {
        $requete = $this->connexion->pdo()->prepare('DELETE FROM fichiers WHERE id = :id AND nb_references = 0');
        $requete->execute(['id' => $fichier->id]);
        if (1 !== $requete->rowCount()) {
            throw new \LogicException(sprintf('Le fichier %s est encore référencé : suppression refusée.', $fichier->uuid));
        }
        @unlink($this->dossier.'/'.$fichier->chemin);
        if (null !== $fichier->cheminMiniature) {
            @unlink($this->dossier.'/'.$fichier->cheminMiniature);
        }
        $this->logger->info('Image {uuid} supprimée.', ['uuid' => $fichier->uuid]);
    }

    public function cheminAbsolu(Fichier $fichier, bool $miniature = false): string
    {
        return $this->dossier.'/'.($miniature && null !== $fichier->cheminMiniature ? $fichier->cheminMiniature : $fichier->chemin);
    }

    /** Taille maximale annoncée : le paramètre du portail, ou moins si la configuration de PHP l'impose. */
    public function tailleMaximumMo(): int
    {
        $parametre = max(1, (int) $this->parametres->lire('fichiers.taille_max_mo', 10));

        return max(1, min($parametre, intdiv(LimitesEnvoi::fichierOctets(), 1024 * 1024)));
    }

    private static function moduleIdValide(string $moduleId): string
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{1,29}$/', $moduleId)) {
            throw new \InvalidArgumentException('Identifiant de module invalide pour le stockage d’un fichier.');
        }

        return $moduleId;
    }

    private function creerDossiers(string $moduleId, string $date): void
    {
        $this->verifierStockage($this->dossier);
        $dossierModule = $this->dossier.'/'.$moduleId;
        $dossierAnnee = $dossierModule.'/'.substr($date, 0, 4);
        $this->creerDossier($dossierModule);
        $this->creerDossier($dossierAnnee);
        $this->creerDossier($dossierAnnee.'/'.substr($date, 5, 2));
    }

    private function creerDossier(string $dossier): void
    {
        if (is_link($dossier)) {
            throw new \RuntimeException('Un lien symbolique est interdit dans le stockage des fichiers.');
        }
        if (!is_dir($dossier) && !@mkdir($dossier, 0o770) && !is_dir($dossier)) {
            throw new \RuntimeException('Impossible de créer '.$dossier);
        }
        if (is_link($dossier)) {
            throw new \RuntimeException('Un lien symbolique est interdit dans le stockage des fichiers.');
        }
        $this->verifierStockage($dossier);
    }

    private function verifierStockage(string $destination): void
    {
        $racine = realpath($this->racineInstallation);
        $uploads = realpath($this->dossier);
        $reel = realpath($destination);
        $relatif = $destination === $this->dossier ? '' : (str_starts_with($destination, $this->dossier.'/') ? substr($destination, strlen($this->dossier) + 1) : null);
        $attendu = false === $uploads || null === $relatif ? false : $uploads.('' === $relatif ? '' : '/'.$relatif);
        if (false === $racine || false === $uploads || false === $reel || $uploads !== $racine.'/var/uploads'
            || false === $attendu || $reel !== $attendu || ($reel !== $uploads && !str_starts_with($reel, $uploads.'/'))) {
            throw new \RuntimeException('Le stockage des fichiers doit rester sous var/uploads de l’installation Portal.');
        }
        $statRacine = @stat($racine);
        $statDestination = @stat($reel);
        if (false === $statRacine || false === $statDestination || $statRacine['dev'] !== $statDestination['dev']) {
            throw new \RuntimeException('Le stockage doit rester sur le système de fichiers de l’installation Portal.');
        }
    }

    private function charger(string $source, string $mime): \GdImage
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($source),
            'image/png' => @imagecreatefrompng($source),
            'image/webp' => \function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false,
            default => false,
        };
        if (!$image instanceof \GdImage) {
            throw new FichierRefuse('core.fichiers.erreurs.illisible');
        }

        return $image;
    }

    /** Applique l'orientation EXIF (photos de téléphone) avant que les métadonnées ne disparaissent. */
    private function redresser(\GdImage $image, string $source, string $mime): \GdImage
    {
        if ('image/jpeg' !== $mime || !\function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($source);
        $orientation = \is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        if (\in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };
        if (0 !== $angle) {
            $tournee = imagerotate($image, $angle, 0);
            if ($tournee instanceof \GdImage) {
                return $tournee;
            }
        }

        return $image;
    }

    private static function redimensionner(\GdImage $image, int $cote): \GdImage
    {
        $largeur = imagesx($image);
        $hauteur = imagesy($image);
        $ratio = min(1, $cote / max($largeur, $hauteur));
        $nouvelleLargeur = max(1, (int) round($largeur * $ratio));
        $nouvelleHauteur = max(1, (int) round($hauteur * $ratio));
        $copie = imagecreatetruecolor($nouvelleLargeur, $nouvelleHauteur);
        imagealphablending($copie, false);
        imagesavealpha($copie, true);
        imagefill($copie, 0, 0, (int) imagecolorallocatealpha($copie, 0, 0, 0, 127));
        imagecopyresampled($copie, $image, 0, 0, 0, 0, $nouvelleLargeur, $nouvelleHauteur, $largeur, $hauteur);

        return $copie;
    }

    private static function enregistrer(\GdImage $image, string $chemin, bool $png): void
    {
        if ($png) {
            $ok = imagepng($image, $chemin, 6);
        } else {
            // JPEG : fond blanc sous une éventuelle transparence (WebP).
            $fond = imagecreatetruecolor(imagesx($image), imagesy($image));
            imagefill($fond, 0, 0, (int) imagecolorallocate($fond, 255, 255, 255));
            imagecopy($fond, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
            imageinterlace($fond, true);
            $ok = imagejpeg($fond, $chemin, 82);
        }
        if (!$ok) {
            throw new \RuntimeException('Écriture de l\'image impossible : '.$chemin);
        }
        @chmod($chemin, 0o660);
    }

    private static function uuid(): string
    {
        $octets = random_bytes(16);
        $octets[6] = \chr((\ord($octets[6]) & 0x0F) | 0x40);
        $octets[8] = \chr((\ord($octets[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($octets), 4));
    }

    /** @param array<string, mixed> $ligne */
    private static function hydrater(array $ligne): Fichier
    {
        return new Fichier(
            (int) $ligne['id'],
            (string) $ligne['uuid'],
            (string) $ligne['chemin'],
            null === $ligne['chemin_miniature'] ? null : (string) $ligne['chemin_miniature'],
            (string) $ligne['type_mime'],
            (int) $ligne['taille_octets'],
            null === $ligne['largeur'] ? null : (int) $ligne['largeur'],
            null === $ligne['hauteur'] ? null : (int) $ligne['hauteur'],
            (string) $ligne['sha256'],
            (int) $ligne['nb_references'],
            1 === (int) $ligne['public'],
        );
    }
}
