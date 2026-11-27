<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Domain;

/** Pièces numérotées par année, sans trou (ADR 0030). */
enum TypePiece: string
{
    case Encaissement = 'ENC';
    case Remise = 'REM';

    /** ENC, 2026, 42 → « ENC-2026-0042 ». */
    public function numero(int $annee, int $rang): string
    {
        return sprintf('%s-%04d-%04d', $this->value, $annee, $rang);
    }

    public static function estNumero(string $texte): bool
    {
        return 1 === preg_match('/^(ENC|REM)-\d{4}-\d{4,}$/', $texte);
    }
}
