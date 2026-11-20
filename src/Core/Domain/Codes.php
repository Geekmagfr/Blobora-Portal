<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain;

/** Codes techniques stables déduits d'un libellé (« Très bon » → « tres_bon »). */
final class Codes
{
    public static function depuisLibelle(string $libelle, int $longueurMax = 50): string
    {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $libelle);
        $code = trim((string) preg_replace('/[^a-z0-9]+/', '_', \is_string($ascii) ? $ascii : strtolower($libelle)), '_');
        $code = substr('' === $code ? 'valeur' : $code, 0, $longueurMax);
        if (1 !== preg_match('/^[a-z]/', $code)) {
            $code = substr('v_'.$code, 0, $longueurMax);
        }

        return rtrim($code, '_');
    }

    /**
     * Premier code libre : « code », puis « code_2 », « code_3 »….
     *
     * @param \Closure(string): bool $existe
     */
    public static function libre(string $code, \Closure $existe, int $longueurMax = 50): string
    {
        $candidat = $code;
        for ($n = 2; $existe($candidat); ++$n) {
            $suffixe = '_'.$n;
            $candidat = substr($code, 0, $longueurMax - \strlen($suffixe)).$suffixe;
        }

        return $candidat;
    }

    /** Couleur « #rrggbb » normalisée en minuscules, ou null si vide. Lève une exception si invalide. */
    public static function couleur(string $saisie): ?string
    {
        $saisie = strtolower(trim($saisie));
        if ('' === $saisie) {
            return null;
        }
        if (1 !== preg_match('/^#[0-9a-f]{6}$/', $saisie)) {
            throw new \InvalidArgumentException('couleur');
        }

        return $saisie;
    }
}
