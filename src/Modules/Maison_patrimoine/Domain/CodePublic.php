<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Code d'un chantier ou d'un équipement dans les adresses : 10 caractères aléatoires (base 62), jamais la clé SQL. */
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
