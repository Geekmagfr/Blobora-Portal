<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Identite;

use PortailAsso\Core\Domain\Securite\Role;

/**
 * Validation des applications connectées (SPECIFICATION.md §17.1, ADR 0023).
 *
 * Adresses de retour : absolues, en HTTPS (HTTP admis seulement hors
 * production, pour les essais locaux), sans fragment ni identifiants,
 * comparées ensuite à l'identique par league/oauth2-server.
 */
final class ReglesApplication
{
    public const NOM_MAX = 100;

    public const ADRESSES_MAX = 5;

    public const ADRESSE_MAX = 500;

    /** @return array{0: string, 1: ?string} nom nettoyé, clé d'erreur éventuelle */
    public static function nom(string $saisie): array
    {
        $nom = trim(preg_replace('/\s+/u', ' ', $saisie) ?? '');
        if ('' === $nom) {
            return [$nom, 'core.applications.erreurs.nom_vide'];
        }
        if (mb_strlen($nom) > self::NOM_MAX) {
            return [$nom, 'core.applications.erreurs.nom_long'];
        }

        return [$nom, null];
    }

    /** @return array{0: list<string>, 1: ?string} adresses retenues, clé d'erreur éventuelle */
    public static function adressesRetour(string $saisie, bool $httpAutorise): array
    {
        $adresses = [];
        foreach (preg_split('/\s+/', trim($saisie)) ?: [] as $ligne) {
            if ('' === $ligne) {
                continue;
            }
            if (!self::adresseValide($ligne, $httpAutorise)) {
                return [[], 'core.applications.erreurs.adresse'];
            }
            $adresses[$ligne] = $ligne;
        }
        if ([] === $adresses) {
            return [[], 'core.applications.erreurs.adresse_vide'];
        }
        if (\count($adresses) > self::ADRESSES_MAX) {
            return [[], 'core.applications.erreurs.adresses_max'];
        }

        return [array_values($adresses), null];
    }

    /** @return array{0: ?string, 1: ?string} adresse de déconnexion (facultative), clé d'erreur éventuelle */
    public static function adresseDeconnexion(string $saisie, bool $httpAutorise): array
    {
        $adresse = trim($saisie);
        if ('' === $adresse) {
            return [null, null];
        }

        return self::adresseValide($adresse, $httpAutorise) ? [$adresse, null] : [$adresse, 'core.applications.erreurs.adresse_deconnexion'];
    }

    public static function adresseValide(string $adresse, bool $httpAutorise): bool
    {
        if (\strlen($adresse) > self::ADRESSE_MAX || 1 === preg_match('/[\s\x00-\x1f<>"\\\\]/', $adresse)) {
            return false;
        }
        $parties = parse_url($adresse);
        if (false === $parties || !isset($parties['scheme'], $parties['host']) || isset($parties['user']) || isset($parties['pass']) || isset($parties['fragment'])) {
            return false;
        }
        $schema = strtolower($parties['scheme']);

        return 'https' === $schema || ('http' === $schema && $httpAutorise);
    }

    public static function origineDe(string $adresse): ?string
    {
        $parties = parse_url($adresse);
        if (false === $parties || !isset($parties['scheme'], $parties['host'])) {
            return null;
        }

        return strtolower($parties['scheme']).'://'.strtolower($parties['host']).(isset($parties['port']) ? ':'.$parties['port'] : '');
    }

    /**
     * Découpe une adresse pour l'aide aux administrateurs : schéma, hôte, port,
     * chemin, paramètres.
     *
     * @return array{schema: string, hote: string, port: string, chemin: string, parametres: string}
     */
    public static function parties(string $adresse): array
    {
        $p = parse_url($adresse);
        $p = false === $p ? [] : $p;

        return [
            'schema' => strtolower((string) ($p['scheme'] ?? '')),
            'hote' => strtolower((string) ($p['host'] ?? '')),
            'port' => isset($p['port']) ? (string) $p['port'] : '',
            'chemin' => (string) ($p['path'] ?? ''),
            'parametres' => (string) ($p['query'] ?? ''),
        ];
    }

    /**
     * Ce qui distingue l'adresse reçue d'une adresse autorisée (comparaison à
     * l'identique, comme league/oauth2-server) ; liste vide si elles sont égales
     * à la casse près du schéma et de l'hôte.
     *
     * @return list<array{partie: string, recue: string, autorisee: string}>
     */
    public static function differences(string $recue, string $autorisee): array
    {
        $a = self::parties($recue);
        $b = self::parties($autorisee);
        $differences = [];
        foreach ($a as $partie => $valeur) {
            if ($valeur !== $b[$partie]) {
                $differences[] = ['partie' => $partie, 'recue' => $valeur, 'autorisee' => $b[$partie]];
            }
        }
        if ([] === $differences && $recue !== $autorisee) {
            $differences[] = ['partie' => 'casse', 'recue' => $recue, 'autorisee' => $autorisee];
        }

        return $differences;
    }

    public static function role(mixed $saisie): Role
    {
        return \is_string($saisie) ? (Role::tryFrom($saisie) ?? Role::Benevole) : Role::Benevole;
    }
}
