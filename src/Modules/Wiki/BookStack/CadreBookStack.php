<?php

declare(strict_types=1);

namespace Blobora\Modules\Wiki\BookStack;

/**
 * BookStack affiché dans le portail (modules/wiki/SPECIFICATION.md §3.4, comme
 * Talk : ADR 0028). Pour que le navigateur l'accepte, BookStack doit citer le
 * portail dans ALLOWED_IFRAME_HOSTS ; le portail n'admet dans son cadre que
 * l'origine de BookStack.
 */
final class CadreBookStack
{
    public const AFFICHAGE_INTEGRE = 'integre';

    public const AFFICHAGE_ONGLET = 'onglet';

    /** « https://wiki.exemple.fr » pour « https://wiki.exemple.fr/bookstack » ; null si l'adresse n'est pas http(s). */
    public static function origine(string $adresse): ?string
    {
        $parties = parse_url($adresse);
        if (!\is_array($parties) || !\in_array(strtolower($parties['scheme'] ?? ''), ['http', 'https'], true) || '' === ($parties['host'] ?? '')) {
            return null;
        }

        return strtolower($parties['scheme']).'://'.strtolower($parties['host']).(isset($parties['port']) ? ':'.$parties['port'] : '');
    }

    /** Ligne à recopier dans le fichier .env de BookStack pour qu'il accepte d'être affiché dans le portail. */
    public static function ligneEnv(string $portail): string
    {
        return 'ALLOWED_IFRAME_HOSTS="'.(self::origine($portail) ?? $portail).'"';
    }
}
