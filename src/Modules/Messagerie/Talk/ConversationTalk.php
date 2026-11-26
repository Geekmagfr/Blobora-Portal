<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Messagerie\Talk;

/**
 * Jeton d'une conversation Talk, saisi tel quel ou extrait de son adresse
 * (https://cloud.exemple.fr/call/abc123de).
 */
final class ConversationTalk
{
    public static function jeton(string $saisie): ?string
    {
        $saisie = trim($saisie);
        if (1 === preg_match('#/call/([a-z0-9]{4,30})(?:[/?\#]|$)#', $saisie, $m)) {
            return $m[1];
        }

        return 1 === preg_match('/^[a-z0-9]{4,30}$/', $saisie) ? $saisie : null;
    }
}
