<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Caisse\Accueil;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\AFaireInterface;
use PortailAsso\Core\Kernel\Module\ElementAFaire;
use PortailAsso\Core\Kernel\Module\Urgence;
use PortailAsso\Modules\Caisse\Infrastructure\EnvoiDepot;
use PortailAsso\Modules\Caisse\Permissions;

/** Écritures que Paheko a refusées ou n'a pas reçues : à voir dans Administration → Caisse. */
final class AFaireEnvois implements AFaireInterface
{
    public function __construct(private readonly EnvoiDepot $envois)
    {
    }

    public function id(): string
    {
        return 'caisse.envois_en_erreur';
    }

    public function permission(): string
    {
        return Permissions::CONFIGURER;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        $erreurs = $this->envois->compteurs()['erreur'];

        return 0 === $erreurs ? [] : [new ElementAFaire(Urgence::Attention, 'caisse.a_faire.etiquette', 'caisse.a_faire.envois', ['nombre' => $erreurs],
            '/admin/caisse#paheko', 'caisse.a_faire.voir')];
    }
}
