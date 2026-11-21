<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Identite;

use PortailAsso\Core\Infrastructure\Securite\Chiffreur;

/**
 * Identifiant « sub » publié pour un compte : stable, propre à chaque
 * application (deux applications ne peuvent pas recouper leurs comptes), et
 * qui ne révèle ni le numéro interne ni l'identifiant de connexion
 * (SPECIFICATION.md §17.1).
 */
final class SujetOpaque
{
    public function __construct(private readonly Chiffreur $chiffreur)
    {
    }

    public function pour(string $clientId, int $utilisateurId): string
    {
        $empreinte = hash_hmac('sha256', $clientId.'|'.$utilisateurId, $this->chiffreur->cle('oidc.sujet'), true);

        return rtrim(strtr(base64_encode($empreinte), '+/', '-_'), '=');
    }
}
