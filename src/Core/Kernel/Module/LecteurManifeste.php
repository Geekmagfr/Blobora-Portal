<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel\Module;

use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Kernel\Vocabulaire;

/**
 * Lit et valide un `module.json` ou un `noyau.json` (docs/specifications/modules.md §3).
 * Lecture JSON stricte, sans dépendance (ADR 0014). Toutes les erreurs sont réunies
 * dans une seule ManifesteInvalide, pour qu'un auteur les corrige d'un coup.
 */
final class LecteurManifeste
{
    private const ID = '/^[a-z][a-z0-9_]{1,29}$/';
    private const SEMVER = '/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/';
    private const CONTRAINTE = '/^(?:\*|(?:(?:>=|<=|>|<|=)\s*\d+(?:\.\d+){0,2})(?:\s+(?:>=|<=|>|<|=)\s*\d+(?:\.\d+){0,2})*)$/';
    private const LICENCE = '/^[A-Za-z0-9.+-]+(?:\s+(?:OR|AND|WITH)\s+[A-Za-z0-9.+-]+)*$/';
    private const ICONE = '/^[a-z0-9_-]+\.svg$/';
    private const ESPACE_NOMS = '/^[A-Z][A-Za-z0-9]*(?:\\\\[A-Z][A-Za-z0-9]*)*\\\\$/';
    private const LIENS = ['site', 'depot', 'signaler', 'documentation'];
    /** Code d'une qualité des tiers : celui d'une valeur de liste (50 caractères au plus). */
    private const CODE_QUALITE = '/^[a-z][a-z0-9_]{1,49}$/';
    private const CHAMPS = ['id', 'version', 'nom', 'description', 'description_longue', 'icone', 'auteur', 'licence', 'noyau', 'contrat',
        'dependances', 'desactivable', 'aide', 'liens', 'catalogue', 'services_externes', 'espace_de_noms', 'cle_publique', 'vocabulaire', 'effets',
        'environnements', 'distribue', 'cle_revue', 'composants', 'qualites_tiers'];

    /** @var array<string, Manifeste> */
    private static array $cache = [];

    /**
     * Lit le manifeste d'un dossier de module (`module.json`), ou null s'il n'y en a pas.
     *
     * @throws ManifesteInvalide
     */
    public static function dansDossier(string $dossier, string $fichier = 'module.json'): ?Manifeste
    {
        $chemin = rtrim($dossier, '/').'/'.$fichier;
        if (!is_file($chemin)) {
            return null;
        }
        // Clé = contenu : un fichier modifié dans la même seconde, à taille égale, est relu.
        $contenu = @file_get_contents($chemin);
        if (false === $contenu) {
            throw new ManifesteInvalide($chemin, ['fichier illisible']);
        }

        return self::$cache[$chemin.'|'.md5($contenu)] ??= self::lire($contenu, $chemin, \dirname($chemin));
    }

    /** @throws ManifesteInvalide */
    public static function lireFichier(string $chemin): Manifeste
    {
        $contenu = @file_get_contents($chemin);
        if (false === $contenu) {
            throw new ManifesteInvalide($chemin, ['fichier illisible']);
        }

        return self::lire($contenu, $chemin, \dirname($chemin));
    }

    /** @throws ManifesteInvalide */
    public static function lire(string $json, string $source, ?string $dossier = null): Manifeste
    {
        try {
            $donnees = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ManifesteInvalide($source, ['JSON invalide : '.$e->getMessage()]);
        }
        if (!\is_array($donnees) || array_is_list($donnees)) {
            throw new ManifesteInvalide($source, ['un objet JSON est attendu']);
        }

        $erreurs = [];
        foreach (array_keys($donnees) as $champ) {
            if (!\in_array($champ, self::CHAMPS, true)) {
                $erreurs[] = sprintf('champ inconnu « %s »', $champ);
            }
        }

        $id = self::chaine($donnees, 'id', $erreurs);
        if (null !== $id && 1 !== preg_match(self::ID, $id)) {
            $erreurs[] = 'id : minuscules, chiffres et _, 2 à 30 caractères, commençant par une lettre';
        }
        $version = self::chaine($donnees, 'version', $erreurs);
        if (null !== $version && 1 !== preg_match(self::SEMVER, $version)) {
            $erreurs[] = 'version : numéro SemVer attendu (ex. 1.4.0)';
        }
        $nom = self::chaine($donnees, 'nom', $erreurs);
        $description = self::chaine($donnees, 'description', $erreurs);
        $licence = self::chaine($donnees, 'licence', $erreurs);
        if (null !== $licence && 1 !== preg_match(self::LICENCE, $licence)) {
            $erreurs[] = 'licence : identifiant SPDX attendu (ex. AGPL-3.0-or-later)';
        }
        $noyau = self::chaine($donnees, 'noyau', $erreurs);
        if (null !== $noyau && 1 !== preg_match(self::CONTRAINTE, $noyau)) {
            $erreurs[] = 'noyau : contrainte de version attendue (ex. ">=1.11 <2")';
        }

        $contrat = $donnees['contrat'] ?? null;
        if (!\is_int($contrat)) {
            $erreurs[] = 'contrat : entier obligatoire (version de ModuleInterface, ex. 1)';
            $contrat = 0;
        }

        $icone = $donnees['icone'] ?? null;
        if (!\is_string($icone) || 1 !== preg_match(self::ICONE, $icone)) {
            $erreurs[] = 'icone : nom de fichier SVG du dossier attendu (ex. icone.svg)';
            $icone = null;
        }

        $auteur = $donnees['auteur'] ?? null;
        $auteurNom = \is_array($auteur) ? ($auteur['nom'] ?? null) : null;
        $auteurUrl = \is_array($auteur) ? ($auteur['url'] ?? null) : null;
        if (!\is_string($auteurNom) || '' === trim($auteurNom)) {
            $erreurs[] = 'auteur : objet { "nom": …, "url": … } avec un nom';
            $auteurNom = '';
        }
        if (null !== $auteurUrl && (!\is_string($auteurUrl) || !self::urlHttps($auteurUrl))) {
            $erreurs[] = 'auteur.url : adresse https:// attendue';
            $auteurUrl = null;
        }

        $dependances = [];
        $brut = $donnees['dependances'] ?? [];
        if (!\is_array($brut) || ([] !== $brut && array_is_list($brut))) {
            $erreurs[] = 'dependances : objet { "module": "contrainte" } attendu';
        } else {
            foreach ($brut as $module => $contrainte) {
                $module = (string) $module;
                if ('core' === $module) {
                    $erreurs[] = 'dependances : le noyau se déclare dans « noyau », pas ici';
                } elseif (1 !== preg_match(self::ID, $module) || !\is_string($contrainte) || 1 !== preg_match(self::CONTRAINTE, $contrainte)) {
                    $erreurs[] = sprintf('dependances.%s : contrainte de version attendue (ex. ">=1.2")', $module);
                } else {
                    $dependances[$module] = $contrainte;
                }
            }
        }

        $desactivable = $donnees['desactivable'] ?? true;
        if (!\is_bool($desactivable)) {
            $erreurs[] = 'desactivable : true ou false';
            $desactivable = true;
        }
        $aide = $donnees['aide'] ?? null;
        if (null !== $aide && (!\is_string($aide) || 1 !== preg_match(self::ID, $aide))) {
            $erreurs[] = 'aide : identifiant de composant d\'aide attendu';
            $aide = null;
        }

        $liens = [];
        $brut = $donnees['liens'] ?? [];
        if (!\is_array($brut) || ([] !== $brut && array_is_list($brut))) {
            $erreurs[] = 'liens : objet attendu';
        } else {
            foreach ($brut as $nature => $url) {
                if (!\in_array($nature, self::LIENS, true)) {
                    $erreurs[] = sprintf('liens.%s : nature inconnue (site, depot, signaler, documentation)', (string) $nature);
                } elseif (!\is_string($url) || !self::urlHttps($url)) {
                    $erreurs[] = sprintf('liens.%s : adresse https:// attendue', (string) $nature);
                } else {
                    $liens[(string) $nature] = $url;
                }
            }
        }

        $catalogue = self::listeChaines($donnees, 'catalogue', $erreurs);
        foreach ($catalogue as $url) {
            if (!self::urlHttps($url)) {
                $erreurs[] = 'catalogue : chaque adresse doit commencer par https://';
            }
        }
        $services = self::listeChaines($donnees, 'services_externes', $erreurs);
        // Effets hors du portail que produit le module (ADR 0043) : affichage seulement, la garde s'applique de toute façon.
        $effets = self::listeChaines($donnees, 'effets', $erreurs);
        foreach ($effets as $effet) {
            if (null === Effet::tryFrom($effet)) {
                $erreurs[] = sprintf('effets : « %s » inconnu (effets du noyau : %s)', $effet, implode(', ', array_map(static fn (Effet $e): string => $e->value, Effet::cases())));
            }
        }

        // Environnements où le module a le droit d'exister (ADR 0045) : absent = tous.
        $environnements = null;
        if (\array_key_exists('environnements', $donnees)) {
            $noms = self::listeChaines($donnees, 'environnements', $erreurs);
            $environnements = [];
            foreach ($noms as $nom) {
                $environnement = EnvironnementPortail::depuisConfiguration($nom);
                if (null === $environnement) {
                    $erreurs[] = sprintf('environnements : « %s » inconnu (valeurs sans accent : %s)', $nom, implode(', ', array_map(static fn (EnvironnementPortail $e): string => $e->value, EnvironnementPortail::cases())));
                } elseif (!\in_array($environnement, $environnements, true)) {
                    $environnements[] = $environnement;
                }
            }
            if ([] === $noms) {
                $erreurs[] = 'environnements : liste non vide attendue (champ absent : tous les environnements)';
            }
        }
        $distribue = $donnees['distribue'] ?? true;
        if (!\is_bool($distribue)) {
            $erreurs[] = 'distribue : true ou false';
            $distribue = true;
        }

        $espace = $donnees['espace_de_noms'] ?? null;
        if (null !== $espace && (!\is_string($espace) || 1 !== preg_match(self::ESPACE_NOMS, $espace) || str_starts_with($espace, 'Blobora\\'))) {
            $erreurs[] = 'espace_de_noms : racine PSR-4 propre à l\'auteur, terminée par \\ (ex. "Rustine\\\\Parrainage\\\\")';
            $espace = null;
        }
        $cle = $donnees['cle_publique'] ?? null;
        if (null !== $cle && (!\is_string($cle) || 32 !== \strlen((string) base64_decode($cle, true)))) {
            $erreurs[] = 'cle_publique : clé publique Ed25519 en base64 (32 octets) attendue';
            $cle = null;
        }
        // Logiciels tiers hors Composer, crédités dans À propos.
        $composants = [];
        $brut = $donnees['composants'] ?? [];
        if (!\is_array($brut) || !array_is_list($brut)) {
            $erreurs[] = 'composants : liste attendue';
            $brut = [];
        }
        foreach ($brut as $index => $composant) {
            $valide = \is_array($composant);
            foreach (['nom', 'licence', 'url', 'usage'] as $champ) {
                $valide = $valide && \is_string($composant[$champ] ?? null) && '' !== trim($composant[$champ]);
            }
            $versionComposant = \is_array($composant) ? ($composant['version'] ?? null) : null;
            if (!$valide || !str_starts_with((string) $composant['url'], 'https://') || (null !== $versionComposant && !\is_string($versionComposant))) {
                $erreurs[] = sprintf('composants[%d] : nom, licence, url (https) et usage attendus', $index);
                continue;
            }
            $composants[] = ['nom' => trim($composant['nom']), 'licence' => trim($composant['licence']), 'url' => $composant['url'],
                'usage' => trim($composant['usage']), 'version' => $versionComposant];
        }
        $cleRevue = $donnees['cle_revue'] ?? null;
        if (null !== $cleRevue && (!\is_string($cleRevue) || 32 !== \strlen((string) base64_decode($cleRevue, true)))) {
            $erreurs[] = 'cle_revue : clé publique Ed25519 en base64 (32 octets) attendue';
            $cleRevue = null;
        }
        if (isset($donnees['description_longue']) && !\is_string($donnees['description_longue'])) {
            $erreurs[] = 'description_longue : texte attendu';
        }

        $vocabulaire = [];
        if (isset($donnees['vocabulaire'])) {
            if (!\is_array($donnees['vocabulaire']) || array_is_list($donnees['vocabulaire'])) {
                $erreurs[] = 'vocabulaire : objet { terme: { singulier, pluriel, un } } attendu';
            } else {
                foreach ($donnees['vocabulaire'] as $terme => $formes) {
                    if (!isset(Vocabulaire::TERMES[$terme])) {
                        $erreurs[] = sprintf('vocabulaire : terme « %s » inconnu (termes du noyau : %s)', $terme, implode(', ', array_keys(Vocabulaire::TERMES)));
                        continue;
                    }
                    [$propres, $fautes] = Vocabulaire::validerFormes($formes);
                    if ([] !== $fautes) {
                        $erreurs[] = sprintf('vocabulaire.%s : formes singulier, pluriel et un, 40 lettres au plus', $terme);
                        continue;
                    }
                    $vocabulaire[(string) $terme] = $propres;
                }
            }
        }

        $qualites = self::qualitesTiers($donnees, $erreurs);

        if ([] !== $erreurs) {
            throw new ManifesteInvalide($source, $erreurs);
        }

        return new Manifeste(
            id: (string) $id,
            version: (string) $version,
            nom: (string) $nom,
            description: (string) $description,
            icone: $icone,
            auteur: ['nom' => trim((string) $auteurNom), 'url' => $auteurUrl],
            licence: (string) $licence,
            noyau: (string) $noyau,
            contrat: $contrat,
            dependances: $dependances,
            desactivable: $desactivable,
            aide: $aide,
            liens: $liens,
            catalogue: $catalogue,
            servicesExternes: $services,
            effets: array_values(array_unique($effets)),
            espaceDeNoms: $espace,
            clePublique: $cle,
            dossier: $dossier,
            vocabulaire: $vocabulaire,
            environnements: $environnements,
            distribue: $distribue,
            cleRevue: $cleRevue,
            composants: $composants,
            qualitesTiers: $qualites,
            descriptionLongue: isset($donnees['description_longue']) && \is_string($donnees['description_longue']) ? trim($donnees['description_longue']) : null,
        );
    }

    /**
     * `qualites_tiers` : { code: { libelle } } (ADR 0055).
     *
     * @param array<mixed> $donnees
     * @param list<string> $erreurs
     *
     * @return array<string, string> code => libellé
     */
    private static function qualitesTiers(array $donnees, array &$erreurs): array
    {
        if (!isset($donnees['qualites_tiers'])) {
            return [];
        }
        if (!\is_array($donnees['qualites_tiers']) || array_is_list($donnees['qualites_tiers'])) {
            $erreurs[] = 'qualites_tiers : objet { code: { libelle } } attendu';

            return [];
        }
        $qualites = [];
        foreach ($donnees['qualites_tiers'] as $code => $qualite) {
            $libelle = \is_array($qualite) && \is_string($qualite['libelle'] ?? null) ? trim($qualite['libelle']) : '';
            if (1 !== preg_match(self::CODE_QUALITE, (string) $code)) {
                $erreurs[] = sprintf('qualites_tiers : code « %s » invalide (minuscules, chiffres et _, 2 à 50 caractères)', $code);
            } elseif ('' === $libelle || mb_strlen($libelle) > 100 || [] !== array_diff(array_keys($qualite), ['libelle'])) {
                $erreurs[] = sprintf('qualites_tiers.%s : libellé de 100 caractères au plus attendu, et rien d\'autre', $code);
            } else {
                $qualites[(string) $code] = $libelle;
            }
        }

        return $qualites;
    }

    /**
     * @param array<mixed> $donnees
     * @param list<string> $erreurs
     */
    private static function chaine(array $donnees, string $champ, array &$erreurs): ?string
    {
        $valeur = $donnees[$champ] ?? null;
        if (!\is_string($valeur) || '' === trim($valeur)) {
            $erreurs[] = sprintf('%s : texte obligatoire', $champ);

            return null;
        }

        return trim($valeur);
    }

    /**
     * @param array<mixed> $donnees
     * @param list<string> $erreurs
     *
     * @return list<string>
     */
    private static function listeChaines(array $donnees, string $champ, array &$erreurs): array
    {
        $valeur = $donnees[$champ] ?? [];
        if (!\is_array($valeur) || !array_is_list($valeur)) {
            $erreurs[] = sprintf('%s : liste attendue', $champ);

            return [];
        }
        $liste = [];
        foreach ($valeur as $element) {
            if (!\is_string($element) || '' === trim($element)) {
                $erreurs[] = sprintf('%s : chaque élément doit être un texte', $champ);

                return [];
            }
            $liste[] = trim($element);
        }

        return $liste;
    }

    private static function urlHttps(string $url): bool
    {
        return str_starts_with($url, 'https://') && false !== filter_var($url, FILTER_VALIDATE_URL);
    }
}
