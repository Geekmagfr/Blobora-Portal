<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Public;

/**
 * Validation des réglages de la consultation publique (SPECIFICATION.md §18).
 * Les origines CORS sont des origines exactes (schéma, hôte, port éventuel),
 * sans chemin ni joker : « https://www.leognan-en-transition.fr ».
 */
final class ReglesConsultationPublique
{
    public const ORIGINES_MAX = 10;

    public const CONTACT_MAX = 2000;

    /**
     * @return array{0: list<string>, 1: ?string} origines normalisées, clé d'erreur éventuelle
     */
    public static function origines(string $saisie): array
    {
        $origines = [];
        foreach (preg_split('/[\s,]+/', trim($saisie)) ?: [] as $ligne) {
            if ('' === $ligne) {
                continue;
            }
            $origine = self::origine($ligne);
            if (null === $origine) {
                return [[], 'core.public.erreurs.origine'];
            }
            $origines[$origine] = $origine;
        }
        if (\count($origines) > self::ORIGINES_MAX) {
            return [[], 'core.public.erreurs.origines_max'];
        }

        return [array_values($origines), null];
    }

    /** Origine normalisée (minuscules, sans barre finale), ou null si ce n'en est pas une. */
    public static function origine(string $valeur): ?string
    {
        $valeur = strtolower(rtrim(trim($valeur), '/'));
        if (1 !== preg_match('#^https?://[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*(:\d{1,5})?$#', $valeur)) {
            return null;
        }

        return $valeur;
    }

    /** @return array{0: string, 1: ?string} texte de contact nettoyé, clé d'erreur éventuelle */
    public static function contact(string $saisie): array
    {
        $texte = trim(str_replace("\r\n", "\n", $saisie));

        return mb_strlen($texte) > self::CONTACT_MAX ? [$texte, 'core.public.erreurs.contact'] : [$texte, null];
    }

    /**
     * Choix retenus d'une publication : seulement des codes proposés.
     *
     * @param array<string, string> $proposes
     *
     * @return list<string>
     */
    public static function choix(mixed $saisie, array $proposes): array
    {
        $saisie = \is_array($saisie) ? $saisie : [];

        return array_values(array_filter(array_keys($proposes), static fn (string $code): bool => \in_array($code, $saisie, true)));
    }
}
