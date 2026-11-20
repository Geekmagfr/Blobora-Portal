<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Regroupement;

/**
 * Saisie d'un regroupement : nom obligatoire (100 caractères), description
 * facultative ; et lecture d'une liste de codes d'objets saisis ou scannés
 * (séparés par des espaces, virgules ou retours à la ligne).
 */
final class ReglesRegroupement
{
    public const LONGUEUR_DESCRIPTION = 5000;

    /** Nombre maximal d'objets ajoutés en une fois. */
    public const AJOUT_MAX = 200;

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?array{nom: string, description: ?string}, 1: array<string, string>}
     */
    public static function valider(array $saisie): array
    {
        $nom = trim(\is_string($saisie['nom'] ?? null) ? $saisie['nom'] : '');
        $description = trim(str_replace("\r\n", "\n", \is_string($saisie['description'] ?? null) ? $saisie['description'] : ''));
        $erreurs = [];
        if ('' === $nom) {
            $erreurs['nom'] = 'stock.regroupements.erreurs.nom';
        } elseif (mb_strlen($nom) > 100) {
            $erreurs['nom'] = 'stock.regroupements.erreurs.trop_long';
        }
        if (mb_strlen($description) > self::LONGUEUR_DESCRIPTION) {
            $erreurs['description'] = 'stock.regroupements.erreurs.trop_long';
        }

        return [[] === $erreurs ? ['nom' => $nom, 'description' => '' === $description ? null : $description] : null, $erreurs];
    }

    /**
     * Codes d'objets distincts, en majuscules, dans l'ordre de saisie (le service signale ceux qui n'existent pas).
     *
     * @return list<string>
     */
    public static function codes(mixed $saisie): array
    {
        $morceaux = [];
        foreach (\is_array($saisie) ? $saisie : [$saisie] as $valeur) {
            if (\is_string($valeur)) {
                array_push($morceaux, ...(preg_split('/[\s,;]+/u', $valeur, -1, \PREG_SPLIT_NO_EMPTY) ?: []));
            }
        }
        $codes = [];
        foreach ($morceaux as $morceau) {
            // Un QR code scanné donne l'adresse de la fiche : on garde le code final.
            $code = mb_strtoupper(basename(rtrim($morceau, '/')));
            if ('' !== $code && mb_strlen($code) <= 40 && !\in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }
}
