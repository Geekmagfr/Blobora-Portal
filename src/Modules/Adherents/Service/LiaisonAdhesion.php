<?php

declare(strict_types=1);

namespace Blobora\Modules\Adherents\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Container;
use Blobora\Modules\Caisse\Service\LiaisonEncaissementInterface;

/** L'annulation de l'encaissement d'une cotisation annule l'adhésion (§4.3). */
final class LiaisonAdhesion implements LiaisonEncaissementInterface
{
    public function __construct(private readonly Container $conteneur)
    {
    }

    public function entiteType(): string
    {
        return GestionAdhesions::ENTITE;
    }

    public function encaissementAnnule(int $entiteId, string $motif, Utilisateur $auteur): void
    {
        // Résolu à l'appel : GestionAdhesions dépend lui-même de la Caisse.
        $this->conteneur->get(GestionAdhesions::class)->annulerDepuisEncaissement($entiteId, $motif, $auteur);
    }
}
