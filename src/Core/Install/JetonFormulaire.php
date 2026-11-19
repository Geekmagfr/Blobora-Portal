<?php

declare(strict_types=1);

namespace PortailAsso\Core\Install;

use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;

/**
 * Protection CSRF de l'assistant par « double soumission » : il n'existe pas
 * encore de session (phase 3). Un jeton aléatoire est posé dans un cookie
 * HttpOnly SameSite=Strict limité à /install et recopié dans le formulaire ;
 * un site tiers ne peut ni lire le cookie ni deviner le jeton.
 */
final class JetonFormulaire
{
    public const COOKIE = 'pa_install_jeton';

    public const CHAMP = '_jeton';

    public static function lireOuCreer(Request $requete): string
    {
        $existant = $requete->cookie(self::COOKIE, '');

        return 1 === preg_match('/^[a-f0-9]{64}$/', (string) $existant) ? (string) $existant : bin2hex(random_bytes(32));
    }

    public static function poser(Response $reponse, string $jeton, bool $https): Response
    {
        return $reponse->avecCookie(self::COOKIE, $jeton, [
            'chemin' => '/install',
            'secure' => $https,
            'httpOnly' => true,
            'sameSite' => 'Strict',
        ]);
    }

    public static function estValide(Request $requete): bool
    {
        $cookie = (string) $requete->cookie(self::COOKIE, '');
        $soumis = $requete->post(self::CHAMP);

        return 1 === preg_match('/^[a-f0-9]{64}$/', $cookie)
            && \is_string($soumis)
            && hash_equals($cookie, $soumis);
    }
}
