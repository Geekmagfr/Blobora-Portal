<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Securite;

/**
 * Jeton d'un lien à usage unique (ADR 0044) : 32 octets aléatoires encodés en
 * base64url (43 caractères) dans le lien envoyé ; seule l'empreinte SHA-256
 * est conservée en base, et la recherche se fait sur l'empreinte.
 */
final class JetonUnique
{
    public const LONGUEUR = 43;

    /** Motif d'un jeton dans une adresse (`/mot-de-passe/nouveau/{jeton}`). */
    public const MOTIF = '[A-Za-z0-9_-]{43}';

    private function __construct(public readonly string $valeur)
    {
    }

    public static function generer(): self
    {
        return new self(rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='));
    }

    public function empreinte(): string
    {
        return self::empreinteDe($this->valeur);
    }

    /** Empreinte d'un jeton reçu ; null s'il n'a pas la forme d'un jeton (inutile de chercher en base). */
    public static function empreinteSiValide(string $jeton): ?string
    {
        return 1 === preg_match('/^'.self::MOTIF.'$/D', $jeton) ? self::empreinteDe($jeton) : null;
    }

    private static function empreinteDe(string $jeton): string
    {
        return hash('sha256', $jeton);
    }
}
