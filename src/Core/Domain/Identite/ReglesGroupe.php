<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Identite;

/**
 * Groupes transmis aux applications connectées (SPECIFICATION.md §17.2) :
 * noms des groupes libres, préfixe propre à l'installation.
 *
 * Chaque groupe est transmis comme {gid, displayName} : le gid est stable
 * (« role-benevole », « groupe-12 ») et ne change jamais ; seul le nom affiché
 * porte le préfixe. Changer le préfixe ou renommer un groupe renomme donc le
 * groupe dans l'application (à la connexion suivante) sans en créer un autre :
 * les conversations Talk qui lui sont liées sont conservées.
 */
final class ReglesGroupe
{
    public const NOM_MAX = 80;

    public const DESCRIPTION_MAX = 255;

    public const PREFIXE_MAX = 20;

    /** @return array{0: string, 1: ?string} nom nettoyé, clé d'erreur éventuelle */
    public static function nom(string $saisie): array
    {
        $nom = self::nettoyer($saisie);
        if ('' === $nom) {
            return [$nom, 'core.groupes.erreurs.nom_vide'];
        }

        return mb_strlen($nom) > self::NOM_MAX ? [$nom, 'core.groupes.erreurs.nom_long'] : [$nom, null];
    }

    /** @return array{0: ?string, 1: ?string} */
    public static function description(string $saisie): array
    {
        $description = self::nettoyer($saisie);

        return mb_strlen($description) > self::DESCRIPTION_MAX ? [$description, 'core.groupes.erreurs.description_longue'] : ['' === $description ? null : $description, null];
    }

    /**
     * Préfixe saisi : espaces de fin conservés (« LET — » + nom), pas de
     * caractère de contrôle, 20 caractères au plus, jamais vide.
     *
     * @return array{0: string, 1: ?string}
     */
    public static function prefixe(string $saisie): array
    {
        $prefixe = ltrim(preg_replace('/[\x00-\x1f\x7f]/u', '', $saisie) ?? '');
        if ('' === trim($prefixe)) {
            return [$prefixe, 'core.groupes.erreurs.prefixe_vide'];
        }

        return mb_strlen($prefixe) > self::PREFIXE_MAX ? [$prefixe, 'core.groupes.erreurs.prefixe_long'] : [$prefixe, null];
    }

    /** Préfixe par défaut : initiales du nom de l'association (« Léognan en transition » → « LET — »). */
    public static function prefixeParDefaut(string $association): string
    {
        $initiales = '';
        foreach (preg_split('/[\s\'’-]+/u', trim($association)) ?: [] as $mot) {
            if ('' !== $mot) {
                $initiales .= mb_strtoupper(mb_substr(self::sansAccent($mot), 0, 1));
            }
        }
        $initiales = mb_substr($initiales, 0, 6);

        return ('' !== $initiales ? $initiales : 'ASSO').' — ';
    }

    private static function nettoyer(string $saisie): string
    {
        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1f\x7f]/u', ' ', $saisie) ?? '') ?? '');
    }

    private static function sansAccent(string $texte): string
    {
        $translittere = \function_exists('transliterator_transliterate') ? transliterator_transliterate('Any-Latin; Latin-ASCII', $texte) : false;

        return false !== $translittere ? $translittere : $texte;
    }
}
