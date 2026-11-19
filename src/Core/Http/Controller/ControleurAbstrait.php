<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Http\ContexteSession;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;

abstract class ControleurAbstrait
{
    protected function contexte(Request $requete): ContexteSession
    {
        $contexte = $requete->attribut(ContexteSession::ATTRIBUT);
        if (!$contexte instanceof ContexteSession) {
            throw new \LogicException('Contexte de session absent : SessionMiddleware n\'a pas été exécuté.');
        }

        return $contexte;
    }

    /** Utilisateur connecté ; le contrôle d'accès du noyau garantit sa présence sur les routes non publiques. */
    protected function utilisateur(Request $requete): Utilisateur
    {
        return $this->contexte($requete)->utilisateur() ?? throw HttpException::nonAuthentifie();
    }

    /** @param array<string, scalar> $parametres */
    protected function rediriger(Request $requete, string $url, ?string $message = null, string $type = 'succes', array $parametres = []): Response
    {
        if (null !== $message) {
            $this->contexte($requete)->message($type, $message, $parametres);
        }

        return Response::redirection($url, 303);
    }

    /** Adresse de retour interne uniquement (pas de redirection ouverte vers un autre site). */
    protected static function retourSur(mixed $retour): string
    {
        if (!\is_string($retour) || 1 !== preg_match('#^/(?![/\\\\])[^\s]*$#', $retour) || str_starts_with($retour, '/connexion')) {
            return '/';
        }

        return $retour;
    }
}
