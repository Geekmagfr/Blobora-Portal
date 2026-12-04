<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Courriel;

/**
 * Courriel en texte brut adressé à une seule personne (ADR 0042). Le texte ne
 * contient jamais de secret ; les retours à la ligne du sujet sont interdits
 * (injection d'en-têtes).
 */
final readonly class Courriel
{
    public const SUJET_MAX = 200;

    public const CORPS_MAX = 20000;

    public string $sujet;

    public function __construct(
        public string $destinataire,
        string $sujet,
        public string $texte,
    ) {
        if (!self::adresseValide($destinataire)) {
            throw new \InvalidArgumentException('Adresse de courriel invalide.');
        }
        $sujet = trim(preg_replace('/\s+/u', ' ', $sujet) ?? '');
        if ('' === $sujet) {
            throw new \InvalidArgumentException('Sujet de courriel vide.');
        }
        if ('' === trim($texte) || mb_strlen($texte) > self::CORPS_MAX) {
            throw new \InvalidArgumentException('Texte de courriel vide ou trop long.');
        }
        $this->sujet = mb_substr($sujet, 0, self::SUJET_MAX);
    }

    public static function adresseValide(string $adresse): bool
    {
        return mb_strlen($adresse) <= 190 && false !== filter_var($adresse, FILTER_VALIDATE_EMAIL) && 1 !== preg_match('/[\r\n]/', $adresse);
    }
}
