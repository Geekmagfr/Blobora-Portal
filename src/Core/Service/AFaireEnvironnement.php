<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Securite\PermissionsNoyau;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\Urgence;

/**
 * « À faire » de l'administrateur (environnements.md §3.1) : un portail réel dont la configuration
 * ne dit pas encore s'il est la production ou une copie d'essai.
 */
final class AFaireEnvironnement implements AFaireInterface
{
    public function __construct(private readonly GestionEnvironnement $environnement)
    {
    }

    public function id(): string
    {
        return 'core.environnement';
    }

    public function permission(): string
    {
        return PermissionsNoyau::MAINTENANCE_GERER;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        if (!$this->environnement->aDeclarer()) {
            return [];
        }

        return [new ElementAFaire(Urgence::Attention, 'core.a_faire.etiquettes.environnement', 'core.environnement.a_faire', [], '/admin/maintenance#environnement', 'core.a_faire.actions.voir')];
    }
}
