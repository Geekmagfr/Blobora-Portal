<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Colonnes qu'on associe à celles du fichier importé (SPECIFICATION §9.1). */
enum ColonneEcheance: string
{
    case Numero = 'numero';
    case Date = 'date';
    case Capital = 'capital';
    case Interets = 'interets';
    case Assurance = 'assurance';
    case RestantDu = 'restant_du';

    /** Colonne devinée d'après un titre de colonne, ou null. */
    public static function deviner(string $titre): ?self
    {
        $t = mb_strtolower(trim($titre));
        $t = strtr($t, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'û' => 'u', 'ù' => 'u', 'ô' => 'o', 'à' => 'a']);

        return match (true) {
            str_contains($t, 'restant') || str_contains($t, 'reste') || str_contains($t, ' du') && str_contains($t, 'capital') => self::RestantDu,
            str_contains($t, 'interet') => self::Interets,
            str_contains($t, 'assur') => self::Assurance,
            str_contains($t, 'capital') || str_contains($t, 'amorti') || str_contains($t, 'principal') => self::Capital,
            str_contains($t, 'date') => self::Date,
            str_contains($t, 'n°') || str_contains($t, 'numero') || str_contains($t, 'rang') || 'no' === $t || 'n' === $t => self::Numero,
            default => null,
        };
    }
}
