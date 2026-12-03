<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Catalogue;

/**
 * Produit `catalogue.json` à partir du dépôt (docs/specifications/modules.md §8) :
 * version et contrainte de chaque module (module.json), nouveautés de sa dernière
 * version (versions.json), nouveautés du noyau (titres de la section du CHANGELOG).
 * Utilisé par la CI à chaque version publiée, et par le mainteneur chaque mois pour
 * renouveler la date d'expiration (`php bin/catalogue generer`). Le fichier produit
 * doit ensuite être signé, sans être modifié.
 */
final class GenerateurCatalogue
{
    public const FORMAT = 1;
    public const DUREE_JOURS = 30;
    public const DEPOT = 'https://github.com/Geekmagfr/Blobora-Portal';

    /** Contenu JSON du catalogue (octets exacts à signer). */
    public static function generer(string $racine, \DateTimeImmutable $maintenant, ?string $nouveautesNoyau = null): string
    {
        $maintenant = $maintenant->setTimezone(new \DateTimeZone('UTC'));
        $noyau = self::json($racine.'/src/Core/noyau.json');
        $version = (string) ($noyau['version'] ?? '0.0.0');
        $composants = ['core' => [
            'version' => $version,
            'date' => $maintenant->format('Y-m-d'),
            'nouveautes' => $nouveautesNoyau ?? self::nouveautesDuJournal($racine.'/CHANGELOG.md', $version),
            'archive' => self::DEPOT.'/releases/download/v'.$version.'/blobora-'.$version.'.zip',
        ]];
        $manifestes = glob($racine.'/src/Modules/*/module.json') ?: [];
        sort($manifestes);
        foreach ($manifestes as $fichier) {
            $module = self::json($fichier);
            if (!\is_string($module['id'] ?? null) || !\is_string($module['version'] ?? null)) {
                continue;
            }
            $notes = self::json(\dirname($fichier).'/versions.json');
            $derniere = \is_array($notes[0] ?? null) ? $notes[0] : [];
            $composants[$module['id']] = array_filter([
                'version' => $module['version'],
                'noyau' => \is_string($module['noyau'] ?? null) ? $module['noyau'] : null,
                'date' => \is_string($derniere['date'] ?? null) && ($derniere['version'] ?? null) === $module['version'] ? $derniere['date'] : null,
                'nouveautes' => \is_string($derniere['notes'] ?? null) && ($derniere['version'] ?? null) === $module['version'] ? $derniere['notes'] : '',
            ], static fn ($v): bool => null !== $v);
        }

        return json_encode([
            'format' => self::FORMAT,
            'sequence' => (int) $maintenant->format('YmdHi'),
            'publie_le' => $maintenant->format('Y-m-d\TH:i:s\Z'),
            'expire_le' => $maintenant->modify('+'.self::DUREE_JOURS.' days')->format('Y-m-d\TH:i:s\Z'),
            'composants' => $composants,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }

    /** Trois premiers titres « ### » de la section de cette version (ou « Non publié ») du CHANGELOG, sans le numéro de phase. */
    public static function nouveautesDuJournal(string $fichier, string $version): string
    {
        $lignes = is_file($fichier) ? (file($fichier, FILE_IGNORE_NEW_LINES) ?: []) : [];
        $titres = [];
        $dans = false;
        foreach ($lignes as $ligne) {
            if (str_starts_with($ligne, '## [')) {
                if ($dans) {
                    break;
                }
                $dans = str_starts_with($ligne, '## ['.$version.']') || str_starts_with($ligne, '## [Non publié]');
                continue;
            }
            if ($dans && str_starts_with($ligne, '### ')) {
                $titre = preg_replace('/^Phase \d+ — /u', '', trim(substr($ligne, 4))) ?? '';
                $titres[] = preg_replace('/\s*\(version [\d.]+\)$/u', '', $titre) ?? $titre;
            }
        }

        // Les trois dernières évolutions suffisent : le détail est dans le journal des modifications.
        return mb_substr(implode(' ; ', \array_slice($titres, 0, 3)), 0, 500);
    }

    /** @return array<mixed> */
    private static function json(string $fichier): array
    {
        $donnees = json_decode((string) @file_get_contents($fichier), true);

        return \is_array($donnees) ? $donnees : [];
    }
}
