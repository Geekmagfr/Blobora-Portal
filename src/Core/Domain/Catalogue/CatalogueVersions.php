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

    /** @param array<string, array{version: string, noyau: ?string, date: ?string, nouveautes: string, archive: ?string}> $composants */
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
            ];
        }

        return new self($sequence, $publie, $expire, $composants);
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
