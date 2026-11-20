<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Champ;

/**
 * Validation et normalisation des valeurs des champs personnalisés selon leur
 * type (ARCHITECTURE.md §7). Les valeurs sont enregistrées en JSON :
 *
 * - texte, texte long, URL, liste : chaîne ; sélection multiple : liste de chaînes ;
 * - nombre, montant : nombre JSON ; oui/non : 1 ou 0 ;
 * - date : « 2026-11-20 » ; date-heure : « 2026-11-20 14:30 » ;
 * - tiers, lieu : identifiant.
 *
 * Un champ vide n'est pas enregistré (clé absente). Une valeur de liste retirée
 * des options depuis reste acceptée pour la fiche qui la porte déjà. Les champs
 * absents de $definitions (désactivés, ou d'une autre catégorie) gardent leur
 * valeur : rien n'est perdu (§7.1).
 */
final class Validateur
{
    public const LONGUEUR_TEXTE = 255;

    public const LONGUEUR_TEXTE_LONG = 5000;

    public const LONGUEUR_URL = 500;

    /** Plus grande valeur absolue d'un nombre (colonne DECIMAL(18,4) des champs filtrables). */
    public const NOMBRE_MAX = 99999999999999;

    /**
     * @param list<DefinitionChamp> $definitions champs actifs qui s'appliquent à la fiche
     * @param array<string, mixed> $saisie valeurs saisies, par code
     * @param array<string, mixed> $actuelles valeurs enregistrées
     * @param \Closure(TypeChamp, int, bool): bool $referenceValide tiers ou lieu utilisable (le booléen indique la valeur actuelle)
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>} valeurs à enregistrer, erreurs par code
     */
    public static function valider(array $definitions, array $saisie, array $actuelles, \Closure $referenceValide): array
    {
        $valeurs = $actuelles;
        $erreurs = [];
        foreach ($definitions as $definition) {
            if ($definition->systeme) {
                continue;
            }
            $code = $definition->code;
            [$valeur, $erreur] = self::valeur($definition, $saisie[$code] ?? null, $actuelles[$code] ?? null, $referenceValide);
            if (null === $erreur && null === $valeur && $definition->obligatoire) {
                $erreur = 'core.champs.erreurs.obligatoire';
            }
            if (null !== $erreur) {
                $erreurs[$code] = $erreur;
                continue;
            }
            if (null === $valeur) {
                unset($valeurs[$code]);
            } else {
                $valeurs[$code] = $valeur;
            }
        }
        ksort($valeurs);

        return [$valeurs, $erreurs];
    }

    /**
     * @param \Closure(TypeChamp, int, bool): bool $referenceValide
     *
     * @return array{0: mixed, 1: ?string} valeur normalisée (null si vide), clé d'erreur
     */
    public static function valeur(DefinitionChamp $d, mixed $brut, mixed $actuelle, \Closure $referenceValide): array
    {
        if (TypeChamp::Multi === $d->type) {
            return self::multi($d, $brut, $actuelle);
        }
        if (!\is_scalar($brut) && null !== $brut) {
            return [null, 'core.champs.erreurs.invalide'];
        }
        $texte = trim(str_replace("\r\n", "\n", (string) $brut));
        if ('' === $texte) {
            return [null, null];
        }

        return match ($d->type) {
            TypeChamp::Texte => mb_strlen($texte) > self::LONGUEUR_TEXTE || str_contains($texte, "\n") ? [null, 'core.champs.erreurs.trop_long'] : [$texte, null],
            TypeChamp::TexteLong => mb_strlen($texte) > self::LONGUEUR_TEXTE_LONG ? [null, 'core.champs.erreurs.trop_long'] : [$texte, null],
            TypeChamp::Nombre, TypeChamp::Montant => self::nombre($d, $texte),
            TypeChamp::Date => self::date($texte, '!Y-m-d', 'Y-m-d', 'core.champs.erreurs.date'),
            TypeChamp::DateHeure => self::date(str_replace('T', ' ', $texte), '!Y-m-d H:i', 'Y-m-d H:i', 'core.champs.erreurs.datetime'),
            TypeChamp::Booleen => match ($texte) {
                '1', 'oui' => [1, null],
                '0', 'non' => [0, null],
                default => [null, 'core.champs.erreurs.booleen'],
            },
            TypeChamp::Liste => \in_array($texte, $d->valeurs, true) || $texte === $actuelle ? [$texte, null] : [null, 'core.champs.erreurs.liste'],
            TypeChamp::Tiers, TypeChamp::Lieu => self::reference($d->type, $texte, $actuelle, $referenceValide),
            TypeChamp::Url => self::url($texte),
        };
    }

    /** @return array{0: int|float|null, 1: ?string} */
    public static function nombre(DefinitionChamp $d, string $texte): array
    {
        $texte = str_replace([' ', "\u{a0}", "\u{202f}", ','], ['', '', '', '.'], $texte);
        if (1 !== preg_match('/^-?\d+(\.\d+)?$/', $texte)) {
            return [null, TypeChamp::Montant === $d->type ? 'core.champs.erreurs.montant' : 'core.champs.erreurs.nombre'];
        }
        $decimales = str_contains($texte, '.') ? \strlen(rtrim(substr($texte, (int) strpos($texte, '.') + 1), '0')) : 0;
        if ($decimales > (TypeChamp::Montant === $d->type ? 2 : 4)) {
            return [null, 'core.champs.erreurs.decimales'];
        }
        $nombre = 0 === $decimales ? (int) round((float) $texte) : round((float) $texte, $decimales);
        if (abs($nombre) > self::NOMBRE_MAX) {
            return [null, 'core.champs.erreurs.nombre'];
        }
        if (null !== $d->min && $nombre < $d->min) {
            return [null, 'core.champs.erreurs.min'];
        }
        if (null !== $d->max && $nombre > $d->max) {
            return [null, 'core.champs.erreurs.max'];
        }

        return [$nombre, null];
    }

    /** @return array{0: ?string, 1: ?string} */
    private static function date(string $texte, string $format, string $sortie, string $erreur): array
    {
        $date = \DateTimeImmutable::createFromFormat($format, $texte);
        $date = false === $date ? false : $date->format($sortie);
        if (false === $date || $date !== $texte || (int) substr($date, 0, 4) < 1000) {
            return [null, $erreur];
        }

        return [$date, null];
    }

    /**
     * @param \Closure(TypeChamp, int, bool): bool $referenceValide
     *
     * @return array{0: ?int, 1: ?string}
     */
    private static function reference(TypeChamp $type, string $texte, mixed $actuelle, \Closure $referenceValide): array
    {
        if (1 !== preg_match('/^[1-9]\d{0,18}$/', $texte)) {
            return [null, 'core.champs.erreurs.reference'];
        }
        $id = (int) $texte;

        return $referenceValide($type, $id, $id === $actuelle) ? [$id, null] : [null, 'core.champs.erreurs.reference'];
    }

    /** @return array{0: ?string, 1: ?string} */
    private static function url(string $texte): array
    {
        $schema = strtolower((string) parse_url($texte, PHP_URL_SCHEME));
        if (mb_strlen($texte) > self::LONGUEUR_URL || false === filter_var($texte, FILTER_VALIDATE_URL) || !\in_array($schema, ['http', 'https'], true)) {
            return [null, 'core.champs.erreurs.url'];
        }

        return [$texte, null];
    }

    /** @return array{0: ?list<string>, 1: ?string} */
    private static function multi(DefinitionChamp $d, mixed $brut, mixed $actuelle): array
    {
        $choisies = \is_array($brut) ? $brut : (null === $brut || '' === $brut ? [] : [$brut]);
        $anciennes = \is_array($actuelle) ? $actuelle : [];
        $valeurs = [];
        foreach ($choisies as $valeur) {
            if (!\is_string($valeur) || '' === trim($valeur)) {
                continue;
            }
            if (!\in_array($valeur, $d->valeurs, true) && !\in_array($valeur, $anciennes, true)) {
                return [null, 'core.champs.erreurs.liste'];
            }
            $valeurs[$valeur] = true;
        }
        // Ordre des options, puis les anciennes valeurs retirées des options.
        $ordre = array_merge($d->valeurs, array_values(array_filter($anciennes, 'is_string')));
        $resultat = array_values(array_filter(array_unique($ordre), static fn (string $v): bool => isset($valeurs[$v])));

        return [[] === $resultat ? null : $resultat, null];
    }
}
