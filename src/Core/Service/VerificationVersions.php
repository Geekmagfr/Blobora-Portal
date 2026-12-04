<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Catalogue\CatalogueRefuse;
use Blobora\Core\Domain\Catalogue\CatalogueVersions;
use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Http\ClientHttpInterface;
use Blobora\Core\Infrastructure\Persistence\AuteursConfianceDepot;
use Blobora\Core\Infrastructure\Persistence\CatalogueDepot;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleAbstrait;
use Blobora\Core\Kernel\Module\ModuleRegistry;

/**
 * Vérification des versions disponibles (docs/specifications/modules.md §8, ADR 0037).
 *
 * - Catalogue officiel : adresses de `noyau.json`, essayées dans l'ordre, signature
 *   Ed25519 vérifiée avec la clé publique du projet.
 * - Catalogue d'un module tiers : adresses de son manifeste, signé par sa clé, qui doit
 *   être approuvée (Auteurs de confiance) ; il ne peut annoncer que ce module.
 * - Jamais pendant une requête de personne : seulement par la tâche quotidienne.
 * - Le résultat est un cache (CatalogueDepot) ; la présentation (badges, onglet, « À faire »)
 *   compare les versions annoncées aux versions installées.
 */
final class VerificationVersions
{
    public const SOURCE_OFFICIELLE = 'officiel';
    public const OCTETS_MAX = 262144;
    public const DELAI = 10;

    /**
     * @param list<string> $adresses adresses du catalogue officiel, dans l'ordre
     * @param bool $active false : MISES_A_JOUR_VERIFIER = false (aucune requête)
     */
    public function __construct(
        private readonly ClientHttpInterface $client,
        private readonly CatalogueDepot $depot,
        private readonly ModuleRegistry $modules,
        private readonly AuteursConfianceDepot $auteurs,
        private readonly array $adresses,
        private readonly ?string $clePublique,
        private readonly bool $active,
    ) {
    }

    public function active(): bool
    {
        return $this->active;
    }

    /**
     * Lit chaque catalogue et mémorise le résultat.
     *
     * @return array<string, string> source => statut (« ok » ou code de CatalogueRefuse)
     */
    public function verifier(\DateTimeImmutable $maintenant): array
    {
        if (!$this->active || !$this->depot->disponible()) {
            return [];
        }
        $tiers = $this->tiersAvecCatalogue();
        $officiels = array_values(array_diff(['core', ...array_keys($this->modules->disponibles())], array_keys($tiers)));
        $resultats = [self::SOURCE_OFFICIELLE => $this->lireSource(self::SOURCE_OFFICIELLE, $this->adresses, $this->clePublique, $officiels, $maintenant)[0]];
        foreach ($tiers as $id => [$adresses, $cle]) {
            $resultats[$id] = $this->lireSource($id, $adresses, $cle, [$id], $maintenant)[0];
        }

        return $resultats;
    }

    /**
     * Relit le catalogue officiel à l'instant, signature vérifiée (lancement d'une mise à jour,
     * docs/specifications/mises-a-jour.md §7) : on n'installe jamais d'après le cache seul.
     *
     * @throws CatalogueRefuse
     */
    public function catalogueOfficiel(\DateTimeImmutable $maintenant): CatalogueVersions
    {
        if (!$this->active) {
            throw new CatalogueRefuse(CatalogueRefuse::INJOIGNABLE, 'vérification des versions désactivée');
        }
        $officiels = array_values(array_diff(['core', ...array_keys($this->modules->disponibles())], array_keys($this->tiersAvecCatalogue())));
        [$raison, $catalogue] = $this->lireSource(self::SOURCE_OFFICIELLE, $this->adresses, $this->clePublique, $officiels, $maintenant);

        return $catalogue ?? throw new CatalogueRefuse($raison);
    }

    /** Clé publique du projet (vérification des archives officielles). */
    public function clePublique(): ?string
    {
        return $this->clePublique;
    }

    /**
     * Mise à jour annoncée pour un composant installé, ou null s'il est à jour.
     *
     * @param array<string, array{version: string, noyau: ?string, nouveautes: string, date_version: ?string}> $versions catalogue mémorisé (CatalogueDepot::versions)
     *
     * @return array{version: string, compatible: bool, noyau: ?string, nouveautes: string, date: ?string}|null
     */
    public static function miseAJour(array $versions, string $composant, string $installee): ?array
    {
        $annonce = $versions[$composant] ?? null;
        if (null === $annonce || !version_compare($annonce['version'], $installee, '>')) {
            return null;
        }
        $noyau = $annonce['noyau'] ?? null;

        return [
            'version' => $annonce['version'],
            'compatible' => null === $noyau || 'core' === $composant || ModuleRegistry::satisfait(Kernel::VERSION, $noyau),
            'noyau' => $noyau,
            'nouveautes' => $annonce['nouveautes'],
            'date' => $annonce['date_version'] ?? null,
        ];
    }

    /**
     * @param list<string> $adresses
     * @param list<string> $composants composants que cette source peut annoncer
     *
     * @return array{0: string, 1: ?CatalogueVersions} statut (« ok » ou code de refus), catalogue accepté
     */
    private function lireSource(string $source, array $adresses, ?string $cle, array $composants, \DateTimeImmutable $maintenant): array
    {
        if (null === $cle || '' === $cle) {
            $this->depot->noterEchec($source, CatalogueRefuse::CLE_ABSENTE, $maintenant);

            return [CatalogueRefuse::CLE_ABSENTE, null];
        }
        $derniere = $this->depot->source($source)['sequence'] ?? null;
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
                $lu = CatalogueVersions::lire($catalogue['corps'], $maintenant, $derniere);
            } catch (CatalogueRefuse $e) {
                // Une autre adresse peut servir un catalogue valable : on essaie la suivante.
                $raison = $e->raison;
                continue;
            } catch (\Throwable) {
                $raison = CatalogueRefuse::SIGNATURE;
                continue;
            }
            $this->depot->noterSucces($source, $adresse, $lu, $composants, $maintenant);

            return ['ok', $lu];
        }
        $this->depot->noterEchec($source, $raison, $maintenant);

        return [$raison, null];
    }

    /** @return array<string, array{0: list<string>, 1: ?string}> module tiers => [adresses, clé approuvée] */
    private function tiersAvecCatalogue(): array
    {
        $tiers = [];
        foreach ($this->modules->disponibles() as $id => $module) {
            if (!$this->modules->estTiers($id) || !$module instanceof ModuleAbstrait) {
                continue;
            }
            $manifeste = $module->manifeste();
            if (null === $manifeste || [] === $manifeste->catalogue) {
                continue;
            }
            $cle = null !== $manifeste->clePublique && null !== $this->auteurs->auteurDeCle($manifeste->clePublique) ? $manifeste->clePublique : null;
            $tiers[$id] = [$manifeste->catalogue, $cle];
        }

        return $tiers;
    }
}
