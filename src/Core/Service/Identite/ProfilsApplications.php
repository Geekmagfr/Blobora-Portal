<?php

declare(strict_types=1);

namespace Blobora\Core\Service\Identite;

use Blobora\Core\Domain\Identite\Application;
use Blobora\Core\Domain\Identite\FormatGroupes;
use Blobora\Core\Domain\Identite\ProfilApplication;
use Blobora\Core\Infrastructure\Identite\ApplicationDepot;
use Blobora\Core\Kernel\Module\ModuleRegistry;

/**
 * Profils d'application connectée (ADR 0049) : ceux que déclarent les modules
 * actifs, et celui qui s'applique à une application. Un profil dont le module
 * est désactivé ou désinstallé ne s'applique plus : l'application garde sa
 * connexion avec le profil par défaut (décision d'Eric du 05/12/2026).
 */
final class ProfilsApplications
{
    public const ETAT_DEFAUT = 'defaut';

    public const ETAT_ACTIF = 'actif';

    public const ETAT_INDISPONIBLE = 'indisponible';

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly ApplicationDepot $applications,
    ) {
    }

    /** @return ?array{module: string, profil: ProfilApplication} */
    public function declare(string $code): ?array
    {
        return $this->modules->profilsApplications()[$code] ?? null;
    }

    /** Profil qui s'applique à l'application, null pour le profil par défaut (ou si son module n'est plus actif). */
    public function pour(Application $application): ?ProfilApplication
    {
        return null === $application->profil ? null : ($this->declare($application->profil)['profil'] ?? null);
    }

    public function etat(Application $application): string
    {
        if (null === $application->profil) {
            return self::ETAT_DEFAUT;
        }

        return null === $this->pour($application) ? self::ETAT_INDISPONIBLE : self::ETAT_ACTIF;
    }

    public function formatGroupes(string $clientId): FormatGroupes
    {
        $application = $this->applications->parClientId($clientId);

        return null === $application ? FormatGroupes::Objets : ($this->pour($application)->formatGroupes ?? FormatGroupes::Objets);
    }
}
