<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel;

/**
 * Limites d'envoi de fichiers imposées par PHP (`upload_max_filesize`,
 * `post_max_size`). Une photo de téléphone pèse souvent 3 à 8 Mo, au-delà des
 * 2 Mo par défaut de PHP : `public/.htaccess` et `public/.user.ini` relèvent ces
 * limites, et le portail annonce la limite réellement applicable.
 */
final class LimitesEnvoi
{
    /** Taille maximale d'un fichier envoyé, en octets (la plus petite des deux limites). */
    public static function fichierOctets(): int
    {
        $limites = array_filter([self::octets((string) \ini_get('upload_max_filesize')), self::octets((string) \ini_get('post_max_size'))], static fn (int $o): bool => $o > 0);

        return [] === $limites ? \PHP_INT_MAX : min($limites);
    }

    /** Vrai si PHP a jeté le corps d'un envoi trop lourd (post_max_size dépassé : $_POST et $_FILES vides). */
    public static function corpsRejete(int $longueurAnnoncee): bool
    {
        $maximum = self::octets((string) \ini_get('post_max_size'));

        return $maximum > 0 && $longueurAnnoncee > $maximum;
    }

    /** « 16M » → 16777216 ; « 0 » ou vide → 0 (pas de limite). */
    public static function octets(string $valeur): int
    {
        $valeur = trim($valeur);
        if ('' === $valeur) {
            return 0;
        }
        $nombre = (int) $valeur;

        return match (strtolower(substr($valeur, -1))) {
            'g' => $nombre * 1024 ** 3,
            'm' => $nombre * 1024 ** 2,
            'k' => $nombre * 1024,
            default => $nombre,
        };
    }
}
