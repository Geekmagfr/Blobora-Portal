<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Catalogue;

use Blobora\Core\Domain\Catalogue\CatalogueRefuse;
use Blobora\Core\Domain\Catalogue\CatalogueVersions;
use Blobora\Core\Infrastructure\Http\ClientHttpInterface;

/**
 * Lecture d'un catalogue signé (docs/specifications/modules.md §8) : adresses essayées dans l'ordre,
 * signature Ed25519 vérifiée, format, expiration et anti-rejeu contrôlés. Sans base de données :
 * sert à la tâche quotidienne (VerificationVersions) comme à l'assistant d'installation.
 */
final class LecteurCatalogue
{
    public const OCTETS_MAX = 262144;
    public const DELAI = 10;

    public function __construct(private readonly ClientHttpInterface $client)
    {
    }

    /**
     * @param list<string> $adresses
     *
     * @return array{0: string, 1: ?CatalogueVersions, 2: ?string} statut (« ok » ou code de refus), catalogue accepté, adresse qui l'a servi
     */
    public function lire(array $adresses, ?string $cle, \DateTimeImmutable $maintenant, ?int $derniereSequence = null): array
    {
        if (null === $cle || '' === $cle) {
            return [CatalogueRefuse::CLE_ABSENTE, null, null];
        }
        $raison = CatalogueRefuse::INJOIGNABLE;
        foreach ($adresses as $adresse) {
            $catalogue = $this->client->telecharger($adresse, self::OCTETS_MAX, self::DELAI);
            if (200 !== $catalogue['statut'] || '' === $catalogue['corps']) {
                continue;
            }
            $signature = $this->client->telecharger($adresse.'.sig', 1024, self::DELAI);
            try {
                if (200 !== $signature['statut'] || !SignatureCatalogue::verifier($catalogue['corps'], trim($signature['corps']), $cle)) {
                    throw new CatalogueRefuse(CatalogueRefuse::SIGNATURE);
                }

                return ['ok', CatalogueVersions::lire($catalogue['corps'], $maintenant, $derniereSequence), $adresse];
            } catch (CatalogueRefuse $e) {
                // Une autre adresse peut servir un catalogue valable : on essaie la suivante.
                $raison = $e->raison;
            } catch (\Throwable) {
                $raison = CatalogueRefuse::SIGNATURE;
            }
        }

        return [$raison, null, null];
    }
}
