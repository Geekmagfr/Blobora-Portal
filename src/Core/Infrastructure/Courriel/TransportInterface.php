<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Courriel;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Courriel\ReglagesEnvoi;

/** Envoie un courriel avec des réglages donnés (ADR 0042). */
interface TransportInterface
{
    /**
     * @param string|null $motDePasse mot de passe SMTP déchiffré, jamais journalisé
     *
     * @return string|null null si envoyé, sinon l'erreur (sans secret) à conserver
     */
    public function envoyer(Courriel $courriel, ReglagesEnvoi $reglages, ?string $motDePasse): ?string;
}
