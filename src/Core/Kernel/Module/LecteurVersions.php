<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Module;

/**
 * Notes de version d'un module (`versions.json`, docs/specifications/modules.md §6.1) :
 * un journal simplifié propre à chaque module, lisible sans exécuter son code.
 *
 *     [ { "version": "1.8.0", "date": "2026-11-28", "notes": "Ce qui change, en une ligne." }, … ]
 */
final class LecteurVersions
{
    public const FICHIER = 'versions.json';
    private const NOTES_MAX = 300;

    /**
     * Notes du dossier, de la plus récente à la plus ancienne ; liste vide sans fichier.
     *
     * @return list<array{version: string, date: string, notes: string}>
     *
     * @throws ManifesteInvalide fichier présent mais incorrect
     */
    public static function dansDossier(string $dossier): array
    {
        $chemin = rtrim($dossier, '/').'/'.self::FICHIER;
        if (!is_file($chemin)) {
            return [];
        }

        return self::lire((string) file_get_contents($chemin), $chemin);
    }

    /**
     * @return list<array{version: string, date: string, notes: string}>
     *
     * @throws ManifesteInvalide
     */
    public static function lire(string $json, string $source): array
    {
        try {
            $donnees = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ManifesteInvalide($source, ['JSON invalide : '.$e->getMessage()]);
        }
        if (!\is_array($donnees) || !array_is_list($donnees)) {
            throw new ManifesteInvalide($source, ['une liste d\'entrées est attendue']);
        }

        $erreurs = [];
        $notes = [];
        $precedente = null;
        foreach ($donnees as $rang => $entree) {
            $n = $rang + 1;
            if (!\is_array($entree) || [] !== array_diff(array_keys($entree), ['version', 'date', 'notes'])) {
                $erreurs[] = sprintf('entrée %d : objet { "version", "date", "notes" } attendu', $n);
                continue;
            }
            $version = $entree['version'] ?? null;
            $date = $entree['date'] ?? null;
            $texte = $entree['notes'] ?? null;
            if (!\is_string($version) || 1 !== preg_match('/^\d+\.\d+\.\d+$/', $version)) {
                $erreurs[] = sprintf('entrée %d : version SemVer attendue (ex. 1.4.0)', $n);
                continue;
            }
            $jour = \is_string($date) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
            if (false === $jour || $jour->format('Y-m-d') !== $date) {
                $erreurs[] = sprintf('version %s : date AAAA-MM-JJ attendue', $version);
            }
            if (!\is_string($texte) || '' === trim($texte) || mb_strlen($texte) > self::NOTES_MAX || str_contains($texte, "\n")) {
                $erreurs[] = sprintf('version %s : note d\'une ligne, %d caractères au plus', $version, self::NOTES_MAX);
            }
            if (null !== $precedente && version_compare($version, $precedente, '>=')) {
                $erreurs[] = sprintf('version %s : les entrées vont de la plus récente à la plus ancienne, sans doublon', $version);
            }
            $precedente = $version;
            $notes[] = ['version' => $version, 'date' => \is_string($date) ? $date : '', 'notes' => \is_string($texte) ? trim($texte) : ''];
        }
        if ([] !== $erreurs) {
            throw new ManifesteInvalide($source, $erreurs);
        }

        return $notes;
    }
}
