<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Catalogue;

/**
 * Produit `catalogue.json` à partir du dépôt (docs/specifications/modules.md §8,
 * docs/specifications/mises-a-jour.md §4.4) : version et contrainte de chaque module
 * (module.json), nom et description lisibles (ses traductions), nouveautés de sa dernière
 * version (versions.json), nouveautés du noyau (titres de la section du CHANGELOG).
 *
 * Avec un dossier d'archives (CI, `--archives`), chaque composant dont l'archive y est
 * trouvée reçoit son adresse de téléchargement, son empreinte SHA-256 et sa taille :
 * il devient installable depuis l'interface. Sans dossier, ces champs sont absents.
 * Le fichier produit doit ensuite être signé, sans être modifié (`bin/catalogue publier`).
 */
final class GenerateurCatalogue
{
    public const FORMAT = 1;
    public const DUREE_JOURS = 30;
    public const DEPOT = 'https://github.com/Geekmagfr/Blobora-Portal';

    /** Nom de l'archive du noyau. */
    public static function archiveNoyau(string $version): string
    {
        return 'blobora-'.$version.'.zip';
    }

    /** Nom de l'archive d'un module officiel. */
    public static function archiveModule(string $id, string $version): string
    {
        return 'blobora-'.$id.'-'.$version.'.zip';
    }

    /**
     * Contenu JSON du catalogue (octets exacts à signer).
     *
     * @param ?string $dossierArchives dossier où la CI a construit les archives (empreintes, tailles)
     * @param ?string $etiquette étiquette Git de la version GitHub qui porte les archives
     *                           (par défaut « v » + version du noyau)
     */
    public static function generer(string $racine, \DateTimeImmutable $maintenant, ?string $nouveautesNoyau = null, ?string $dossierArchives = null, ?string $etiquette = null): string
    {
        $maintenant = $maintenant->setTimezone(new \DateTimeZone('UTC'));
        $noyau = self::json($racine.'/src/Core/noyau.json');
        $version = (string) ($noyau['version'] ?? '0.0.0');
        $etiquette ??= 'v'.$version;
        $composer = self::json($racine.'/composer.json');
        $php = $composer['require']['php'] ?? null;
        $composants = ['core' => array_filter([
            'version' => $version,
            'date' => $maintenant->format('Y-m-d'),
            'nouveautes' => $nouveautesNoyau ?? self::nouveautesDuJournal($racine.'/CHANGELOG.md', $version),
            'php' => \is_string($php) ? $php : null,
        ], static fn ($v): bool => null !== $v) + self::archive($dossierArchives, $etiquette, self::archiveNoyau($version))];
        $manifestes = glob($racine.'/src/Modules/*/module.json') ?: [];
        sort($manifestes);
        foreach ($manifestes as $fichier) {
            $module = self::json($fichier);
            // Module non distribué (outil du mainteneur, ADR 0047) : jamais au catalogue.
            if (!\is_string($module['id'] ?? null) || !\is_string($module['version'] ?? null) || false === ($module['distribue'] ?? true)) {
                continue;
            }
            $id = $module['id'];
            $dossier = \dirname($fichier);
            $notes = self::json($dossier.'/versions.json');
            $derniere = \is_array($notes[0] ?? null) ? $notes[0] : [];
            $composants[$id] = array_filter([
                'version' => $module['version'],
                'noyau' => \is_string($module['noyau'] ?? null) ? $module['noyau'] : null,
                'date' => \is_string($derniere['date'] ?? null) && ($derniere['version'] ?? null) === $module['version'] ? $derniere['date'] : null,
                'nouveautes' => \is_string($derniere['notes'] ?? null) && ($derniere['version'] ?? null) === $module['version'] ? $derniere['notes'] : '',
                'officiel' => true,
                'dependances' => \is_array($module['dependances'] ?? null) && [] !== $module['dependances'] ? $module['dependances'] : null,
                'nom' => self::libelle($dossier, $id, $module['nom'] ?? null),
                'description' => self::libelle($dossier, $id, $module['description'] ?? null),
            ], static fn ($v): bool => null !== $v) + self::archive($dossierArchives, $etiquette, self::archiveModule($id, $module['version']));
        }

        return self::encoder([
            'format' => self::FORMAT,
            'sequence' => (int) $maintenant->format('YmdHi'),
            'publie_le' => $maintenant->format('Y-m-d\TH:i:s\Z'),
            'expire_le' => $maintenant->modify('+'.self::DUREE_JOURS.' days')->format('Y-m-d\TH:i:s\Z'),
            'composants' => $composants,
        ]);
    }

    /**
     * Renouvelle un catalogue existant (mensuel) : nouvelle séquence, nouvelles dates,
     * composants inchangés (archives et empreintes comprises).
     */
    public static function renouveler(string $contenu, \DateTimeImmutable $maintenant): string
    {
        $catalogue = json_decode($contenu, true, 64, JSON_THROW_ON_ERROR);
        if (!\is_array($catalogue) || !\is_array($catalogue['composants'] ?? null)) {
            throw new \InvalidArgumentException('Catalogue illisible : « composants » absent.');
        }
        $maintenant = $maintenant->setTimezone(new \DateTimeZone('UTC'));
        $sequence = max((int) $maintenant->format('YmdHi'), (int) ($catalogue['sequence'] ?? 0) + 1);
        $catalogue['sequence'] = $sequence;
        $catalogue['publie_le'] = $maintenant->format('Y-m-d\TH:i:s\Z');
        $catalogue['expire_le'] = $maintenant->modify('+'.self::DUREE_JOURS.' days')->format('Y-m-d\TH:i:s\Z');

        return self::encoder($catalogue);
    }

    /** @param array<mixed> $catalogue */
    public static function encoder(array $catalogue): string
    {
        return json_encode($catalogue, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * Champs d'installation d'une archive présente dans le dossier : adresse, empreinte, taille.
     *
     * @return array{archive?: string, sha256?: string, taille?: int}
     */
    private static function archive(?string $dossier, string $etiquette, string $nom): array
    {
        $chemin = null === $dossier ? null : rtrim($dossier, '/\\').'/'.$nom;
        if (null === $chemin || !is_file($chemin)) {
            return [];
        }

        return [
            'archive' => self::DEPOT.'/releases/download/'.rawurlencode($etiquette).'/'.$nom,
            'sha256' => (string) hash_file('sha256', $chemin),
            'taille' => (int) filesize($chemin),
        ];
    }

    /** Texte lisible d'une clé de traduction du module (module.nom…), lu dans ses propres traductions. */
    private static function libelle(string $dossier, string $id, mixed $cle): ?string
    {
        if (!\is_string($cle) || '' === $cle) {
            return null;
        }
        $fichier = $dossier.'/translations/fr/'.$id.'.php';
        $valeur = is_file($fichier) ? require $fichier : [];
        foreach (\array_slice(explode('.', $cle), 1) as $segment) {
            $valeur = \is_array($valeur) ? ($valeur[$segment] ?? null) : null;
        }

        return \is_string($valeur) ? $valeur : $cle;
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
