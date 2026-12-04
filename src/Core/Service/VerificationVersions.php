<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Catalogue\CatalogueRefuse;
use Blobora\Core\Domain\Catalogue\CatalogueVersions;
use Blobora\Core\Infrastructure\Catalogue\LecteurCatalogue;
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
    public const OCTETS_MAX = LecteurCatalogue::OCTETS_MAX;
    public const DELAI = LecteurCatalogue::DELAI;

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
        private readonly ?RevueBlobora $revue = null,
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
        $resultats = [self::SOURCE_OFFICIELLE => $this->lireSource(self::SOURCE_OFFICIELLE, $this->adresses, $this->clePublique, $this->exclusOfficiel(), $maintenant)[0]];
        foreach ($tiers as $id => [$adresses, $cle]) {
            $resultats[$id] = $this->lireSource($id, $adresses, $cle, ['seul' => $id], $maintenant)[0];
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
        [$raison, $catalogue] = $this->lireSource(self::SOURCE_OFFICIELLE, $this->adresses, $this->clePublique, $this->exclusOfficiel(), $maintenant);

        return $catalogue ?? throw new CatalogueRefuse($raison);
    }

    /**
     * Relit à l'instant le catalogue d'un module d'un autre auteur, signé par sa clé approuvée
     * (mise à jour depuis l'interface, mises-a-jour.md §12.1). Il n'annonce que ce module.
     *
     * @throws CatalogueRefuse
     */
    public function catalogueTiers(string $id, \DateTimeImmutable $maintenant): CatalogueVersions
    {
        $source = $this->tiersAvecCatalogue()[$id] ?? null;
        if (!$this->active || null === $source) {
            throw new CatalogueRefuse(CatalogueRefuse::INJOIGNABLE, 'pas de catalogue pour ce module');
        }
        [$raison, $catalogue] = $this->lireSource($id, $source[0], $source[1], ['seul' => $id], $maintenant);

        return $catalogue ?? throw new CatalogueRefuse($raison);
    }

    /** @return list<string> adresses du catalogue officiel, dans l'ordre */
    public function adresses(): array
    {
        return $this->adresses;
    }

    /** Clé publique du projet (vérification des archives officielles). */
    public function clePublique(): ?string
    {
        return $this->clePublique;
    }

    /**
     * Composants installés dont la version a été retirée par le catalogue (catalogue-blobora.md §6.4).
     *
     * @param array<string, array{retirees?: list<array{version: string, motif: string}>}> $versions catalogue mémorisé (CatalogueDepot::versions)
     * @param array<string, string> $installes composant => version installée
     *
     * @return array<string, array{version: string, motif: string}>
     */
    public static function retirees(array $versions, array $installes): array
    {
        $liste = [];
        foreach ($installes as $composant => $version) {
            $motif = CatalogueVersions::motifRetrait($versions[$composant]['retirees'] ?? [], $version);
            if (null !== $motif) {
                $liste[$composant] = ['version' => $version, 'motif' => $motif];
            }
        }

        return $liste;
    }

    /**
     * Mise à jour annoncée pour un composant installé, ou null s'il est à jour.
     *
     * @param array<string, array{version: string, noyau: ?string, nouveautes: string, date_version: ?string, archive?: ?string, sha256?: ?string, taille?: ?int}> $versions catalogue mémorisé (CatalogueDepot::versions)
     *
     * @return array{version: string, compatible: bool, noyau: ?string, nouveautes: string, date: ?string, installable: bool}|null
     *                                                                                                                             installable : adresse, empreinte et taille connues (mise à jour depuis l'interface, mises-a-jour.md §4.4)
     */
    public static function miseAJour(array $versions, string $composant, string $installee): ?array
    {
        $annonce = $versions[$composant] ?? null;
        if (null === $annonce || !version_compare($annonce['version'], $installee, '>')) {
            return null;
        }
        // Une version retirée n'est jamais proposée (catalogue-blobora.md §6.4).
        if (null !== CatalogueVersions::motifRetrait($annonce['retirees'] ?? [], $annonce['version'])) {
            return null;
        }
        $noyau = $annonce['noyau'] ?? null;

        return [
            'version' => $annonce['version'],
            'compatible' => null === $noyau || 'core' === $composant || ModuleRegistry::satisfait(Kernel::VERSION, $noyau),
            'noyau' => $noyau,
            'nouveautes' => $annonce['nouveautes'],
            'date' => $annonce['date_version'] ?? null,
            'installable' => null !== ($annonce['archive'] ?? null) && null !== ($annonce['sha256'] ?? null) && null !== ($annonce['taille'] ?? null),
        ];
    }

    /**
     * @param list<string> $adresses
     * @param array{seul?: string, sauf?: list<string>} $portee catalogue tiers : son seul module ; officiel : tout sauf les modules tiers installés
     *
     * @return array{0: string, 1: ?CatalogueVersions} statut (« ok » ou code de refus), catalogue accepté
     */
    private function lireSource(string $source, array $adresses, ?string $cle, array $portee, \DateTimeImmutable $maintenant): array
    {
        if (null === $cle || '' === $cle) {
            $this->depot->noterEchec($source, CatalogueRefuse::CLE_ABSENTE, $maintenant);

            return [CatalogueRefuse::CLE_ABSENTE, null];
        }
        $derniere = $this->depot->source($source)['sequence'] ?? null;
        [$raison, $lu, $adresse] = (new LecteurCatalogue($this->client))->lire($adresses, $cle, $maintenant, $derniere);
        if (null !== $lu && null !== $adresse) {
            $composants = isset($portee['seul']) ? [$portee['seul']] : array_values(array_diff(array_keys($lu->composants), $portee['sauf'] ?? []));
            $this->depot->noterSucces($source, $adresse, $lu, $composants, $maintenant);

            return ['ok', $lu];
        }
        $this->depot->noterEchec($source, $raison, $maintenant);

        return [$raison, null];
    }

    /**
     * Le catalogue officiel annonce le noyau et tous les modules officiels, installés ou non (onglet
     * Disponibles) ; jamais un module tiers installé, qui a son propre catalogue.
     *
     * @return array{sauf: list<string>}
     */
    private function exclusOfficiel(): array
    {
        $tiers = array_values(array_filter(array_keys($this->modules->disponibles()), fn (string $id): bool => $this->modules->estTiers($id)));

        return ['sauf' => $tiers];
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
            // Clé approuvée par l'administrateur, ou reconnue par la revue Blobora de la version installée (ADR 0046).
            $cle = null !== $manifeste->clePublique && null !== $this->auteurs->auteurDeCle($manifeste->clePublique) ? $manifeste->clePublique
                : $this->revue?->cleAuteurReconnue($manifeste);
            $tiers[$id] = [$manifeste->catalogue, $cle];
        }

        return $tiers;
    }
}
