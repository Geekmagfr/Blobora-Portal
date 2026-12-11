<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Domain;

/** Liste fermée des opérations du contrat Blobora Git Core v1 (§3). */
enum OperationGit: string
{
    case ListerDepots = 'repository.list';
    case InspecterDepot = 'repository.inspect';
    case ClonerDepot = 'repository.clone';
    case ActualiserDepot = 'repository.fetch';
    case ComparerDepot = 'repository.compare';
    case AvanceRapide = 'repository.fast_forward';
    case ListerBranches = 'branch.list';
    case ListerHistorique = 'history.list';
    case ResumerDifferences = 'diff.summary';

    /**
     * Opérations proposées par le module dans GIT-01 : lecture seule, sans réseau.
     * Les autres opérations du contrat sont refusées (UNSUPPORTED_OPERATION).
     */
    public function disponible(): bool
    {
        return match ($this) {
            self::ListerDepots, self::InspecterDepot, self::ListerBranches,
            self::ListerHistorique, self::ResumerDifferences => true,
            default => false,
        };
    }

    public function exigeDepot(): bool
    {
        return self::ListerDepots !== $this;
    }
}
