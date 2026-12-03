<?php

declare(strict_types=1);

namespace Blobora\Core\Service\Maintenance;

use Blobora\Core\Domain\Maintenance\ControleInterface;
use Blobora\Core\Domain\Maintenance\Ecarts;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\CatalogueDepot;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\VerificationVersions;

/**
 * Maintenance (modules.md §8) : signale un catalogue des versions qui n'a pas pu être lu ou
 * vérifié (injoignable, signature invalide, expiré, rejeu). La tâche quotidienne réessaie
 * d'elle-même : rien à réparer à la main, et aucune requête réseau depuis cet écran.
 */
final class ControleCatalogue implements ControleInterface
{
    public function __construct(
        private readonly CatalogueDepot $catalogue,
        private readonly VerificationVersions $verification,
        private readonly Traducteur $traducteur,
    ) {
    }

    public function code(): string
    {
        return 'core.catalogue';
    }

    public function libelle(): string
    {
        return 'core.catalogue.maintenance.libelle';
    }

    public function aide(): string
    {
        return 'core.catalogue.maintenance.aide';
    }

    public function verifier(): Ecarts
    {
        if (!$this->verification->active()) {
            return new Ecarts(0);
        }
        $exemples = [];
        foreach ($this->catalogue->sources() as $source) {
            // Clé du projet absente : à corriger dans une version du portail, pas par l'administrateur.
            if (\in_array($source['statut'], ['ok', 'cle_absente'], true)) {
                continue;
            }
            $nom = VerificationVersions::SOURCE_OFFICIELLE === $source['source']
                ? $this->traducteur->t('core.catalogue.maintenance.source_officielle')
                : $this->traducteur->t('core.catalogue.maintenance.source_module', ['module' => $source['source']]);
            $exemples[] = $nom.' : '.$this->traducteur->t('core.catalogue.statuts.'.$source['statut']).' ('.(new \DateTimeImmutable($source['verifie_le']))->format('d/m/Y').')';
        }

        return Ecarts::depuis($exemples);
    }

    public function automatique(): bool
    {
        return true;
    }

    public function reparer(?Utilisateur $auteur): int
    {
        // La tâche « core.modules.versions » réessaie chaque jour ; jamais de requête réseau ici.
        return 0;
    }
}
