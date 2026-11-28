<?php

declare(strict_types=1);

namespace Blobora\Modules\Caisse\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\Urgence;
use Blobora\Modules\Caisse\Infrastructure\EnvoiDepot;
use Blobora\Modules\Caisse\Permissions;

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
