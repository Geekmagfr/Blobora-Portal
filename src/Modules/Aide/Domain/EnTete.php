<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Aide\Domain;

/**
 * En-tête d'un fichier d'aide, au format restreint (ADR 0034) : une ligne
 * « cle: valeur » par propriété entre deux lignes « --- » ; une liste s'écrit
 * « [a, b, c] », un entier « 10 », un booléen « oui » / « non ».
 * Pas de YAML : rien d'autre n'est accepté, toute ligne non reconnue est une erreur.
 */
final class EnTete
{
    /**
     * @return array{0: array<string, string|int|bool|list<string>>, 1: string} propriétés, corps du document
     *
     * @throws ErreurAide
     */
    public static function lire(string $source): array
    {
        $source = str_replace(["\r\n", "\r"], "\n", $source);
        if (str_starts_with($source, "\u{FEFF}")) {
            $source = substr($source, 3);
        }
        if (!str_starts_with($source, "---\n")) {
            throw new ErreurAide('en-tête absent : le fichier doit commencer par une ligne « --- »');
        }
        $fin = strpos($source, "\n---\n", 3);
        if (false === $fin) {
            $fin = str_ends_with($source, "\n---") ? \strlen($source) - 4 : false;
        }
        if (false === $fin) {
            throw new ErreurAide('en-tête non fermé : ligne « --- » attendue');
        }
        $lignes = explode("\n", substr($source, 4, $fin - 4 + 1));
        $corps = (string) substr($source, $fin + 5);

        $proprietes = [];
        foreach ($lignes as $numero => $ligne) {
            if ('' === trim($ligne) || str_starts_with(ltrim($ligne), '#')) {
                continue;
            }
            if (1 !== preg_match('/^([a-z][a-z_]*)\s*:\s*(.*)$/', $ligne, $m)) {
                throw new ErreurAide(sprintf('en-tête, ligne %d illisible : « %s »', $numero + 2, $ligne));
            }
            if (isset($proprietes[$m[1]])) {
                throw new ErreurAide(sprintf('en-tête : propriété « %s » déclarée deux fois', $m[1]));
            }
            $proprietes[$m[1]] = self::valeur(trim($m[2]));
        }

        return [$proprietes, ltrim($corps, "\n")];
    }

    /** @return string|int|bool|list<string> */
    private static function valeur(string $brut): string|int|bool|array
    {
        if (str_starts_with($brut, '[')) {
            if (!str_ends_with($brut, ']')) {
                throw new ErreurAide(sprintf('liste non fermée : « %s »', $brut));
            }
            $interieur = trim(substr($brut, 1, -1));

            return '' === $interieur ? [] : array_values(array_map(static fn (string $v): string => self::sansGuillemets(trim($v)), explode(',', $interieur)));
        }
        if (1 === preg_match('/^-?\d+$/', $brut)) {
            return (int) $brut;
        }
        if ('oui' === $brut || 'non' === $brut) {
            return 'oui' === $brut;
        }

        return self::sansGuillemets($brut);
    }

    private static function sansGuillemets(string $valeur): string
    {
        if (\strlen($valeur) >= 2 && (('"' === $valeur[0] && str_ends_with($valeur, '"')) || ("'" === $valeur[0] && str_ends_with($valeur, "'")))) {
            return substr($valeur, 1, -1);
        }

        return $valeur;
    }
}
