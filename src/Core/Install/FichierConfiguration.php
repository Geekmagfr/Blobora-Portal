<?php

declare(strict_types=1);

namespace Blobora\Core\Install;

use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Kernel\Config;

/**
 * Écriture de var/config.php, partagée par l'assistant d'installation, l'écran de mise à jour
 * et `bin/console environnement:declarer` (docs/specifications/environnements.md §3.1).
 *
 * Le fichier est régénéré entièrement (tableau PHP exporté) ; une écriture n'est validée
 * qu'après relecture : toutes les valeurs d'avant doivent s'y retrouver à l'identique.
 */
final class FichierConfiguration
{
    /** Copie de l'original gardée avant la déclaration de l'environnement. */
    public const COPIE_AVANT_ENVIRONNEMENT = 'config.php.avant-environnement';

    /** @param array<string, mixed> $config */
    public static function contenu(array $config, string $auteur): string
    {
        return "<?php\n\n// Blobora — configuration écrite par ".$auteur.' le '
            .gmdate('Y-m-d H:i:s')." UTC.\n// Contient des secrets : ne jamais publier, ne jamais commiter.\n\nreturn "
            .var_export($config, true).";\n";
    }

    /**
     * Écriture atomique : fichier temporaire, puis renommage.
     *
     * @param array<string, mixed> $config
     *
     * @throws \RuntimeException
     */
    public static function ecrire(string $fichier, array $config, string $auteur, int $droits = 0o640): void
    {
        $temporaire = $fichier.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (false === @file_put_contents($temporaire, self::contenu($config, $auteur), LOCK_EX)) {
            throw new \RuntimeException('Écriture impossible : '.$temporaire);
        }
        @chmod($temporaire, $droits);
        if (!@rename($temporaire, $fichier)) {
            @unlink($temporaire);
            throw new \RuntimeException('Remplacement impossible : '.$fichier);
        }
        if (\function_exists('opcache_invalidate')) {
            @opcache_invalidate($fichier, true);
        }
    }

    /** Le portail peut-il réécrire sa configuration (fichier et dossier modifiables) ? */
    public static function modifiable(string $dossierVar): bool
    {
        $fichier = rtrim($dossierVar, '/').'/'.Config::FICHIER;

        return is_file($fichier) && is_writable($fichier) && is_writable(\dirname($fichier));
    }

    /** La clé `environnement` est-elle déjà écrite dans le fichier (indépendamment des variables PORTAIL_*) ? */
    public static function environnementEcrit(string $dossierVar): bool
    {
        $lu = self::lire(rtrim($dossierVar, '/').'/'.Config::FICHIER);

        return \is_array($lu['environnement'] ?? null) && \is_string($lu['environnement']['nom'] ?? null) && '' !== $lu['environnement']['nom'];
    }

    /** Ligne à copier dans var/config.php quand le portail ne peut pas l'écrire lui-même. */
    public static function ligne(EnvironnementPortail $environnement, ?string $courrielControle): string
    {
        $valeurs = ["'nom' => ".var_export($environnement->value, true)];
        if (null !== $courrielControle && '' !== $courrielControle) {
            $valeurs[] = "'courriel_controle' => ".var_export($courrielControle, true);
        }

        return "'environnement' => [".implode(', ', $valeurs).'],';
    }

    /**
     * Ajoute la clé `environnement` à var/config.php en gardant tout le reste.
     *
     * @throws \RuntimeException fichier absent, non modifiable, clé déjà présente (sans $forcer) ou relecture différente
     */
    public static function declarerEnvironnement(string $dossierVar, EnvironnementPortail $environnement, ?string $courrielControle, bool $forcer = false): void
    {
        $dossierVar = rtrim($dossierVar, '/');
        $fichier = $dossierVar.'/'.Config::FICHIER;
        $avant = self::lire($fichier);
        if (null === $avant) {
            throw new \RuntimeException('Configuration absente ou illisible : '.$fichier);
        }
        if (!$forcer && isset($avant['environnement']['nom'])) {
            throw new \RuntimeException('L\'environnement est déjà déclaré dans var/config.php.');
        }
        if (!self::modifiable($dossierVar)) {
            throw new \RuntimeException('var/config.php n\'est pas modifiable par le portail.');
        }

        $apres = $avant;
        $apres['environnement'] = ['nom' => $environnement->value]
            + (null !== $courrielControle && '' !== $courrielControle ? ['courriel_controle' => $courrielControle] : [])
            + (\is_array($avant['environnement'] ?? null) ? array_diff_key($avant['environnement'], ['nom' => 1, 'courriel_controle' => 1]) : []);

        $copie = $dossierVar.'/'.self::COPIE_AVANT_ENVIRONNEMENT;
        if (!@copy($fichier, $copie)) {
            throw new \RuntimeException('Copie de sauvegarde impossible : '.$copie);
        }
        @chmod($copie, 0o600);
        // Réécriture sur place (pas de renommage) : le fichier garde son propriétaire, son groupe et ses
        // droits. Un fichier recréé par bin/console appartiendrait au compte du déploiement et deviendrait
        // illisible pour le serveur web.
        $contenu = self::contenu($apres, 'la déclaration de l\'environnement');
        if (\strlen($contenu) !== @file_put_contents($fichier, $contenu, LOCK_EX)) {
            @copy($copie, $fichier);
            throw new \RuntimeException('Écriture de var/config.php impossible : l\'original a été remis.');
        }

        if (self::lire($fichier) !== $apres) {
            @copy($copie, $fichier);
            if (\function_exists('opcache_invalidate')) {
                @opcache_invalidate($fichier, true);
            }
            throw new \RuntimeException('Relecture de var/config.php différente : l\'original a été remis.');
        }
    }

    /** @return array<string, mixed>|null */
    private static function lire(string $fichier): ?array
    {
        if (!is_file($fichier)) {
            return null;
        }
        if (\function_exists('opcache_invalidate')) {
            @opcache_invalidate($fichier, true);
        }
        $lu = (static fn (string $chemin): mixed => require $chemin)($fichier);

        return \is_array($lu) ? $lu : null;
    }
}
