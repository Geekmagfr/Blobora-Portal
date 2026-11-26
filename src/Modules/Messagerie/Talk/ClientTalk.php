<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Messagerie\Talk;

use PortailAsso\Core\Infrastructure\Http\ClientHttpInterface;

/**
 * Robot Nextcloud Talk (API « bots-v1 ») : message signé HMAC-SHA256 sur
 * (aléa ‖ message) avec le secret partagé du robot, envoyé en HTTPS.
 */
final class ClientTalk
{
    public function __construct(private readonly ClientHttpInterface $http)
    {
    }

    /** @return int statut HTTP (201 : publié ; 401 : robot non activé dans la conversation ; 0 : injoignable) */
    public function publier(string $adresseNextcloud, string $secret, string $conversation, string $message, string $reference): int
    {
        $aleatoire = bin2hex(random_bytes(32));

        return $this->http->posterJson(
            rtrim($adresseNextcloud, '/').'/ocs/v2.php/apps/spreed/api/v1/bot/'.rawurlencode($conversation).'/message',
            ['message' => $message, 'referenceId' => hash('sha256', $reference)],
            [
                'OCS-APIRequest' => 'true',
                'X-Nextcloud-Talk-Bot-Random' => $aleatoire,
                'X-Nextcloud-Talk-Bot-Signature' => hash_hmac('sha256', $aleatoire.$message, $secret),
            ],
        );
    }
}
