<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Infrastructure\Catalogue\SignatureCatalogue;
use PortailAsso\Core\Infrastructure\Catalogue\SignatureModule;
use PortailAsso\Core\Infrastructure\Persistence\AuteursConfianceDepot;
use PortailAsso\Core\Kernel\Module\Manifeste;

/**
 * Niveau de confiance d'un module (docs/specifications/modules.md §4.1, ADR 0037) :
 * - **officiel** : livré dans src/Modules avec le portail ;
 * - **verifie** : module tiers dont tous les fichiers sont signés par une clé d'auteur approuvée ;
 * - **non_verifie** : module tiers sans signature, signature invalide ou clé non approuvée.
 */
final class ConfianceModules
{
    /** @var array<string, array{niveau: string, auteur: ?string, empreinte: ?string, raison: ?string}> */
    private array $cache = [];

    public function __construct(private readonly AuteursConfianceDepot $auteurs)
    {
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
        if (null === $auteur) {
            return ['niveau' => 'non_verifie', 'auteur' => null, 'empreinte' => $empreinte, 'raison' => 'core.modules.confiance.raisons.cle_inconnue'];
        }

        return ['niveau' => 'verifie', 'auteur' => $auteur, 'empreinte' => $empreinte, 'raison' => null];
    }
}
