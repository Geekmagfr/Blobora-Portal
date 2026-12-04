<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Catalogue;

/**
 * Catalogue des versions disponibles (docs/specifications/modules.md §8, ADR 0037) :
 * lu après vérification de sa signature, puis contrôlé ici (format, péremption, rejeu).
 *
 *     {
 *       "format": 1, "sequence": 202612051030,
 *       "publie_le": "2026-12-05T10:30:00Z", "expire_le": "2027-01-04T10:30:00Z",
 *       "composants": {
 *         "core":  { "version": "1.17.0", "date": "2026-12-05", "nouveautes": "…", "archive": "https://…" },
 *         "stock": { "version": "1.10.0", "noyau": ">=1.17 <2", "date": "2026-12-05", "nouveautes": "…" }
 *       }
 *     }
 */
final class CatalogueVersions
{
    public const FORMAT = 1;
    private const COMPOSANT = '/^[a-z][a-z0-9_]{1,29}$/';
    private const NOUVEAUTES_MAX = 500;

    private const TEXTE_MAX = 300;

    /**
     * @param array<string, array{version: string, noyau: ?string, date: ?string, nouveautes: string, archive: ?string,
     *     sha256: ?string, taille: ?int, php: ?string, officiel: bool, nom: ?string, description: ?string, dependances: array<string, string>,
     *     retirees: list<array{version: string, motif: string}>}> $composants
     *     sha256, taille, officiel, nom et description : ajoutés en 1.18 (docs/specifications/mises-a-jour.md §4.4) ;
     *     retirees (`versions_retirees`) : ajouté en 1.26 (docs/specifications/catalogue-blobora.md §6.4)
     */
    private function __construct(
        public readonly int $sequence,
        public readonly \DateTimeImmutable $publieLe,
        public readonly \DateTimeImmutable $expireLe,
        public readonly array $composants,
    ) {
    }

    /**
     * @param int|null $derniereSequence dernier numéro accepté pour cette source (anti-rejeu)
     *
     * @throws CatalogueRefuse
     */
    public static function lire(string $json, \DateTimeImmutable $maintenant, ?int $derniereSequence): self
    {
        try {
            $donnees = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new CatalogueRefuse(CatalogueRefuse::FORMAT, 'JSON invalide');
        }
        if (!\is_array($donnees) || self::FORMAT !== ($donnees['format'] ?? null)) {
            throw new CatalogueRefuse(CatalogueRefuse::FORMAT, 'format 1 attendu');
        }
        $sequence = $donnees['sequence'] ?? null;
        if (!\is_int($sequence) || $sequence <= 0) {
            throw new CatalogueRefuse(CatalogueRefuse::FORMAT, 'sequence entière attendue');
        }
        $publie = self::instant($donnees['publie_le'] ?? null);
        $expire = self::instant($donnees['expire_le'] ?? null);
        if (null === $publie || null === $expire || $expire <= $publie) {
            throw new CatalogueRefuse(CatalogueRefuse::FORMAT, 'dates publie_le et expire_le attendues');
        }
        if ($expire <= $maintenant) {
            throw new CatalogueRefuse(CatalogueRefuse::EXPIRE, 'expiré le '.$expire->format('Y-m-d'));
        }
        if (null !== $derniereSequence && $sequence < $derniereSequence) {
            throw new CatalogueRefuse(CatalogueRefuse::REJEU, sprintf('séquence %d antérieure à %d', $sequence, $derniereSequence));
        }
        $liste = $donnees['composants'] ?? null;
        if (!\is_array($liste) || array_is_list($liste)) {
            throw new CatalogueRefuse(CatalogueRefuse::FORMAT, 'composants attendus');
        }
        $composants = [];
        foreach ($liste as $id => $entree) {
            $id = (string) $id;
            $version = \is_array($entree) ? ($entree['version'] ?? null) : null;
            if (1 !== preg_match(self::COMPOSANT, $id) || !\is_string($version) || 1 !== preg_match('/^\d+\.\d+\.\d+$/', $version)) {
                throw new CatalogueRefuse(CatalogueRefuse::FORMAT, 'composant '.$id.' : version SemVer attendue');
            }
            $noyau = $entree['noyau'] ?? null;
            $date = $entree['date'] ?? null;
            $nouveautes = $entree['nouveautes'] ?? '';
            $archive = $entree['archive'] ?? null;
            $sha256 = $entree['sha256'] ?? null;
            $taille = $entree['taille'] ?? null;
            $officiel = $entree['officiel'] ?? false;
            $nom = $entree['nom'] ?? null;
            $description = $entree['description'] ?? null;
            $php = $entree['php'] ?? null;
            $dependances = $entree['dependances'] ?? [];
            if (!\is_array($dependances) || array_is_list($dependances) && [] !== $dependances) {
                throw new CatalogueRefuse(CatalogueRefuse::FORMAT, 'composant '.$id.' : dépendances invalides');
            }
            foreach ($dependances as $dependance => $contrainte) {
                if (1 !== preg_match(self::COMPOSANT, (string) $dependance) || !\is_string($contrainte) || 1 !== preg_match('/^(\*|(?:(?:>=|<=|>|<|=)?\d+(?:\.\d+){0,2} ?)+)$/', trim($contrainte))) {
                    throw new CatalogueRefuse(CatalogueRefuse::FORMAT, 'composant '.$id.' : dépendance '.$dependance.' invalide');
                }
            }
            if ((null !== $php && (!\is_string($php) || 1 !== preg_match('/^(\*|(?:(?:>=|<=|>|<|=)?\d+(?:\.\d+){0,2} ?)+)$/', trim($php))))
                || (null !== $sha256 && (!\is_string($sha256) || 1 !== preg_match('/^[0-9a-f]{64}$/', $sha256)))
                || (null !== $taille && (!\is_int($taille) || $taille < 1))
                || !\is_bool($officiel)
                || (null !== $nom && !\is_string($nom))
                || (null !== $description && !\is_string($description))) {
                throw new CatalogueRefuse(CatalogueRefuse::FORMAT, 'composant '.$id.' : champs sha256, taille, officiel, nom ou description invalides');
            }
            $retirees = [];
            $brut = $entree['versions_retirees'] ?? [];
            if (!\is_array($brut) || !array_is_list($brut)) {
                throw new CatalogueRefuse(CatalogueRefuse::FORMAT, 'composant '.$id.' : versions_retirees invalides');
            }
            foreach ($brut as $retiree) {
                $versionRetiree = \is_array($retiree) ? ($retiree['version'] ?? null) : null;
                $motif = \is_array($retiree) ? ($retiree['motif'] ?? '') : null;
                if (!\is_string($versionRetiree) || 1 !== preg_match('/^\d+\.\d+\.\d+$/', $versionRetiree) || !\is_string($motif)) {
                    throw new CatalogueRefuse(CatalogueRefuse::FORMAT, 'composant '.$id.' : version retirée invalide');
                }
                $retirees[] = ['version' => $versionRetiree, 'motif' => mb_substr(trim(preg_replace('/\s+/u', ' ', $motif) ?? ''), 0, self::TEXTE_MAX)];
            }
            if ((null !== $noyau && (!\is_string($noyau) || 1 !== preg_match('/^(\*|(?:(?:>=|<=|>|<|=)?\d+(?:\.\d+){0,2} ?)+)$/', trim($noyau))))
                || (null !== $date && (!\is_string($date) || false === \DateTimeImmutable::createFromFormat('!Y-m-d', $date)))
                || !\is_string($nouveautes)
                || (null !== $archive && (!\is_string($archive) || !str_starts_with($archive, 'https://')))) {
                throw new CatalogueRefuse(CatalogueRefuse::FORMAT, 'composant '.$id.' : champs noyau, date, nouveautes ou archive invalides');
            }
            $composants[$id] = [
                'version' => $version,
                'noyau' => null === $noyau ? null : trim($noyau),
                'date' => $date,
                'nouveautes' => mb_substr(trim(preg_replace('/\s+/u', ' ', $nouveautes) ?? ''), 0, self::NOUVEAUTES_MAX),
                'archive' => $archive,
                'sha256' => $sha256,
                'taille' => $taille,
                'php' => null === $php ? null : trim($php),
                'officiel' => $officiel,
                'nom' => null === $nom ? null : mb_substr(trim($nom), 0, self::TEXTE_MAX),
                'description' => null === $description ? null : mb_substr(trim($description), 0, self::TEXTE_MAX),
                'dependances' => array_map('trim', $dependances),
                'retirees' => $retirees,
            ];
        }

        return new self($sequence, $publie, $expire, $composants);
    }

    /**
     * Motif du retrait d'une version d'un composant, ou null si elle n'est pas retirée (catalogue-blobora.md §6.4).
     *
     * @param list<array{version: string, motif: string}> $retirees
     */
    public static function motifRetrait(array $retirees, string $version): ?string
    {
        foreach ($retirees as $retiree) {
            if ($retiree['version'] === $version) {
                return $retiree['motif'];
            }
        }

        return null;
    }

    /** Vrai si le composant peut être installé depuis l'interface : adresse, empreinte et taille connues (§4.4). */
    public function installable(string $id): bool
    {
        $entree = $this->composants[$id] ?? null;

        return null !== $entree && null !== $entree['archive'] && null !== $entree['sha256'] && null !== $entree['taille'];
    }

    private static function instant(mixed $valeur): ?\DateTimeImmutable
    {
        if (!\is_string($valeur) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $valeur)) {
            return null;
        }
        $instant = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s\Z', $valeur, new \DateTimeZone('UTC'));

        return false === $instant ? null : $instant;
    }
}
