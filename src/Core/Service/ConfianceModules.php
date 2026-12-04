<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Catalogue\SignatureModule;
use Blobora\Core\Infrastructure\Persistence\AuteursConfianceDepot;
use Blobora\Core\Kernel\Module\Manifeste;

/**
 * Niveau de confiance d'un module (docs/specifications/modules.md §4.1, ADR 0037) :
 * - **officiel** : livré dans src/Modules avec le portail ;
 * - **verifie_blobora** : module tiers signé par son auteur et contresigné par la revue Blobora (ADR 0046) ;
 * - **verifie** : module tiers dont tous les fichiers sont signés par une clé d'auteur approuvée ;
 * - **non_verifie** : module tiers sans signature, signature invalide ou clé non approuvée.
 */
final class ConfianceModules
{
    /** @var array<string, array{niveau: string, auteur: ?string, empreinte: ?string, raison: ?string, revu_le?: string, empreinte_revue?: ?string}> */
    private array $cache = [];

    public function __construct(
        private readonly AuteursConfianceDepot $auteurs,
        private readonly ?RevueBlobora $revue = null,
    ) {
    }

    /** @return array{niveau: string, auteur: ?string, empreinte: ?string, raison: ?string} */
    public function evaluer(?Manifeste $manifeste, bool $tiers): array
    {
        if (!$tiers) {
            return ['niveau' => 'officiel', 'auteur' => null, 'empreinte' => null, 'raison' => null];
        }
        if (null === $manifeste || null === $manifeste->dossier) {
            return ['niveau' => 'non_verifie', 'auteur' => null, 'empreinte' => null, 'raison' => 'core.modules.confiance.raisons.illisible'];
        }

        return $this->cache[$manifeste->id] ??= $this->calculer($manifeste);
    }

    /** @return array{niveau: string, auteur: ?string, empreinte: ?string, raison: ?string} */
    private function calculer(Manifeste $manifeste): array
    {
        $signature = SignatureModule::verifier((string) $manifeste->dossier, $manifeste->id, $manifeste->version);
        $empreinte = null === $signature['cle_publique'] ? null : SignatureCatalogue::empreinte($signature['cle_publique']);
        if ('absente' === $signature['etat']) {
            return ['niveau' => 'non_verifie', 'auteur' => null, 'empreinte' => null, 'raison' => 'core.modules.confiance.raisons.non_signe'];
        }
        if ('invalide' === $signature['etat']) {
            return ['niveau' => 'non_verifie', 'auteur' => null, 'empreinte' => $empreinte, 'raison' => 'core.modules.confiance.raisons.invalide'];
        }
        $auteur = $this->auteurs->auteurDeCle((string) $signature['cle_publique']);
        // Revue Blobora : prime sur l'approbation locale, qu'elle rend inutile pour installer (ADR 0046).
        $revue = $this->revue?->revue($manifeste);
        if (null !== $revue) {
            return ['niveau' => 'verifie_blobora', 'auteur' => $auteur ?? $manifeste->auteur['nom'], 'empreinte' => $empreinte, 'raison' => null,
                'revu_le' => $revue['revu_le'], 'empreinte_revue' => $this->revue?->empreinte()];
        }
        if (null === $auteur) {
            return ['niveau' => 'non_verifie', 'auteur' => null, 'empreinte' => $empreinte, 'raison' => 'core.modules.confiance.raisons.cle_inconnue'];
        }

        return ['niveau' => 'verifie', 'auteur' => $auteur, 'empreinte' => $empreinte, 'raison' => null];
    }
}
