<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Domain;

/**
 * Code public d'un vêtement, d'un regroupement, d'un lot de prêt ou d'une demande :
 * 10 caractères aléatoires (base 62), jamais la clé SQL. Sert aux liens courts.
 */
final class CodePublic
{
    public const MOTIF = '[A-Za-z0-9]{10}';

    private const ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    public static function generer(): string
    {
        $code = '';
        for ($i = 0; $i < 10; ++$i) {
            $code .= self::ALPHABET[random_int(0, 61)];
        }

        return $code;
    }

    public static function valide(string $code): bool
    {
        return 1 === preg_match('/^'.self::MOTIF.'$/', $code);
    }
}
