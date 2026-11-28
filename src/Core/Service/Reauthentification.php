<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\TentativeDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;

/**
 * Redemande le mot de passe de la personne connectée avant une action lourde de conséquences
 * (accepter un module d'un autre auteur, ADR 0037). Les échecs comptent dans la limitation
 * des tentatives de connexion (10 par 15 minutes, par compte et par adresse).
 */
final class Reauthentification
{
    public function __construct(
        private readonly UtilisateurDepot $utilisateurs,
        private readonly TentativeDepot $tentatives,
    ) {
    }

    public function verifier(Utilisateur $utilisateur, string $motDePasse, string $ip): bool
    {
        if ($this->tentatives->echecsRecentsIdentifiant($utilisateur->identifiant, 15) >= 10 || $this->tentatives->echecsRecentsIp($ip, 15) >= 10) {
            return false;
        }
        $trouve = $this->utilisateurs->avecEmpreinte($utilisateur->identifiant);
        $ok = password_verify($motDePasse, $trouve[1] ?? Authentification::empreinteFactice()) && null !== $trouve && $trouve[0]->id === $utilisateur->id && $trouve[0]->actif;
        $this->tentatives->enregistrer($utilisateur->identifiant, $ip, $ok);

        return $ok;
    }
}
