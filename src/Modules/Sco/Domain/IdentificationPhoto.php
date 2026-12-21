<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Domain;

/**
 * Règles d'identification des photos de classe (SPECIFICATION §8, décisions d'Eric du 21/12/2026) :
 * nom affiché d'une personne saisie en texte, position d'un repère, photo « à identifier ».
 */
final class IdentificationPhoto
{
    /** Une photo sans aucun repère n'est « à identifier » que pendant ce nombre de jours après son ajout. */
    public const JOURS_SANS_REPERE = 60;

    /**
     * Nom d'un camarade ou d'un adulte saisi en texte : complet, ou « Prénom N. » quand le réglage
     * « Prénom et initiale du nom » est choisi.
     */
    public static function nom(?string $prenom, ?string $nom, bool $initiale): string
    {
        $prenom = trim((string) $prenom);
        $nom = trim((string) $nom);
        if ($initiale && '' !== $nom) {
            $nom = mb_strtoupper(mb_substr($nom, 0, 1)).'.';
        }

        return trim($prenom.' '.$nom);
    }

    /**
     * Coordonnée relative (0 à 1) lue depuis un pourcentage saisi (0 à 100) ; null si invalide.
     * Accepte la virgule décimale. Toujours un pourcentage : « 0,5 » est tout près du bord, pas au milieu.
     */
    public static function position(string $saisie): ?float
    {
        $saisie = str_replace(',', '.', trim($saisie));
        if (1 !== preg_match('/^\d{1,3}(\.\d{1,6})?$/', $saisie)) {
            return null;
        }
        $valeur = (float) $saisie / 100;

        return $valeur <= 1 ? round($valeur, 5) : null;
    }

    /**
     * « À identifier » : au moins un repère sans nom ; ou aucun repère, pour une photo ajoutée depuis moins de JOURS_SANS_REPERE jours.
     *
     * @param list<?string> $types type de chaque repère (null : sans nom)
     */
    public static function aIdentifier(array $types, \DateTimeImmutable $ajoutee, \DateTimeImmutable $aujourdhui): bool
    {
        if ([] === $types) {
            return $ajoutee >= $aujourdhui->modify('-'.self::JOURS_SANS_REPERE.' days');
        }

        return \in_array(null, $types, true);
    }
}
