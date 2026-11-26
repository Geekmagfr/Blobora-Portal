<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Messagerie\Talk;

/**
 * Talk affiché dans le portail (phase 30, ADR 0028), sans accès aux données :
 * adresse du cadre et lecture de la politique de sécurité de Nextcloud. Pour que
 * le navigateur accepte d'afficher Nextcloud dans le portail, son en-tête
 * Content-Security-Policy doit citer l'origine du portail dans « frame-ancestors ».
 */
final class CadreNextcloud
{
    public const AFFICHAGE_INTEGRE = 'integre';

    public const AFFICHAGE_ONGLET = 'onglet';

    /**
     * Adresse chargée dans le cadre : avec le numéro du fournisseur `user_oidc`,
     * la connexion par le portail se fait d'elle-même (sans la page de connexion
     * de Nextcloud) puis Talk s'ouvre ; sinon, Talk directement.
     */
    public static function adresse(string $nextcloud, ?int $fournisseur): string
    {
        $nextcloud = rtrim($nextcloud, '/');

        // « /index.php/… » marche avec ou sans adresses courtes (réécriture d'URL) côté Nextcloud.
        return null === $fournisseur
            ? $nextcloud.'/index.php/apps/spreed'
            : $nextcloud.'/index.php/apps/user_oidc/login/'.$fournisseur.'?redirectUrl='.rawurlencode('/index.php/apps/spreed');
    }

    /** Lignes à ajouter dans le site Apache de Nextcloud pour autoriser le seul portail (INSTALLATION.md §8 quater). */
    public static function lignesApache(string $portail): string
    {
        $edition = sprintf('Content-Security-Policy "frame-ancestors \'self\'" "frame-ancestors \'self\' %s"', $portail);

        return "<IfModule mod_headers.c>\n    Header edit {$edition}\n    Header always edit {$edition}\n</IfModule>";
    }

    /** « https://fichiers.exemple.fr » pour « https://fichiers.exemple.fr/nextcloud » ; null si l'adresse n'est pas http(s). */
    public static function origine(string $adresse): ?string
    {
        $parties = parse_url($adresse);
        if (!\is_array($parties) || !\in_array(strtolower($parties['scheme'] ?? ''), ['http', 'https'], true) || '' === ($parties['host'] ?? '')) {
            return null;
        }

        return strtolower($parties['scheme']).'://'.strtolower($parties['host']).(isset($parties['port']) ? ':'.$parties['port'] : '');
    }

    /**
     * Le portail (son origine) peut-il afficher la page dont voici les en-têtes ?
     * Chaque en-tête CSP présent doit l'autoriser (le navigateur les applique
     * tous). Sans CSP, X-Frame-Options décide ; avec, il est ignoré.
     *
     * @param array<string, string> $entetes noms en minuscules
     *
     * @return array{autorise: bool, frame_ancestors: ?string, x_frame_options: ?string}
     */
    public static function encadrable(array $entetes, string $portail): array
    {
        $csp = $entetes['content-security-policy'] ?? null;
        $xfo = $entetes['x-frame-options'] ?? null;
        $directives = [];
        if (null !== $csp) {
            foreach (preg_split('/[;,]/', $csp) ?: [] as $directive) {
                $directive = trim($directive);
                if (str_starts_with(strtolower($directive), 'frame-ancestors')) {
                    $directives[] = trim(substr($directive, \strlen('frame-ancestors')));
                }
            }
        }
        if ([] !== $directives) {
            $autorise = true;
            foreach ($directives as $sources) {
                $autorise = $autorise && self::sourceAutorise($sources, strtolower($portail));
            }

            return ['autorise' => $autorise, 'frame_ancestors' => implode(' | ', $directives), 'x_frame_options' => $xfo];
        }
        $autorise = null === $xfo || '' === trim($xfo);

        return ['autorise' => $autorise, 'frame_ancestors' => null, 'x_frame_options' => $xfo];
    }

    private static function sourceAutorise(string $sources, string $portail): bool
    {
        foreach (preg_split('/\s+/', strtolower(trim($sources))) ?: [] as $source) {
            $source = rtrim($source, '/');
            if ('*' === $source || $source === $portail) {
                return true;
            }
            // Joker de sous-domaine : https://*.exemple.fr
            if (1 === preg_match('#^(https?)://\*\.(.+)$#', $source, $m) && str_starts_with($portail, $m[1].'://') && str_ends_with($portail, '.'.$m[2])) {
                return true;
            }
        }

        return false;
    }
}
