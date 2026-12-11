<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Domain;

/**
 * Codes d'erreur stables du contrat Blobora Git Core v1 (§5).
 *
 * Le code ne change jamais de sens ; le message affiché est reformulé par l'interface.
 */
enum CodeErreurGit: string
{
    case RequeteInvalide = 'INVALID_REQUEST';
    case VersionContratNonPriseEnCharge = 'UNSUPPORTED_CONTRACT_VERSION';
    case OperationNonPriseEnCharge = 'UNSUPPORTED_OPERATION';
    case DepotIntrouvable = 'REPOSITORY_NOT_FOUND';
    case DepotNonGit = 'REPOSITORY_NOT_GIT';
    case CheminNonAutorise = 'PATH_NOT_ALLOWED';
    case LienSymboliqueRefuse = 'PATH_SYMLINK_REJECTED';
    case GitIndisponible = 'GIT_UNAVAILABLE';
    case OperationInterdite = 'OPERATION_FORBIDDEN';
    case DelaiDepasse = 'OPERATION_TIMEOUT';
    case SortieTropVolumineuse = 'OUTPUT_LIMIT_EXCEEDED';
    case EchecGit = 'GIT_OPERATION_FAILED';

    /** Une nouvelle tentative identique peut-elle réussir sans intervention ? */
    public function reessayable(): bool
    {
        return self::DelaiDepasse === $this;
    }

    /** Message générique, sans chemin ni détail système, destiné à l'interface. */
    public function message(): string
    {
        return match ($this) {
            self::RequeteInvalide => 'La demande est mal formée.',
            self::VersionContratNonPriseEnCharge => 'Cette version du contrat Git n’est pas prise en charge.',
            self::OperationNonPriseEnCharge => 'Cette opération n’est pas disponible.',
            self::DepotIntrouvable => 'Ce dépôt n’est pas déclaré sur ce serveur.',
            self::DepotNonGit => 'Le dépôt déclaré n’est pas un dépôt Git valide.',
            self::CheminNonAutorise => 'Le dépôt déclaré sort des emplacements autorisés.',
            self::LienSymboliqueRefuse => 'Le dépôt déclaré passe par un lien symbolique, ce qui est refusé.',
            self::GitIndisponible => 'Git est indisponible sur ce serveur.',
            self::OperationInterdite => 'Vous n’avez pas la permission d’effectuer cette opération.',
            self::DelaiDepasse => 'L’opération a dépassé le délai autorisé.',
            self::SortieTropVolumineuse => 'Le résultat dépasse la taille autorisée.',
            self::EchecGit => 'Git n’a pas pu mener l’opération à bien.',
        };
    }
}
