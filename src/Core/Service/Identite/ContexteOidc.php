<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Identite;

/**
 * État d'une requête OpenID Connect, partagé entre le contrôleur et les dépôts
 * appelés par league/oauth2-server (un noyau par requête) : le « nonce » reçu
 * à l'autorisation, et le code échangé au point « jeton ».
 */
final class ContexteOidc
{
    public ?string $nonce = null;

    public ?string $codeEchange = null;
}
