<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Http;

/** Requêtes sortantes du portail (déconnexion back-channel, robots de messagerie…). */
interface ClientHttpInterface
{
    /**
     * Envoie un formulaire en POST ; jamais de redirection suivie.
     *
     * @param array<string, string> $champs
     *
     * @return int statut HTTP (0 si le serveur est injoignable)
     */
    public function posterFormulaire(string $url, array $champs, int $delaiSecondes = 5): int;
}
