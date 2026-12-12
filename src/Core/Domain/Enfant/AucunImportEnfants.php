<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Enfant;

use Blobora\Core\Domain\Securite\Utilisateur;

/** Sans module qui fournit le référentiel : toute reprise est refusée, avec un message clair. */
final class AucunImportEnfants implements ImportEnfantsInterface
{
    public const REFUS = 'core.referentiel.import_indisponible';

    public function disponible(): bool
    {
        return false;
    }

    public function chercher(string $prenom, ?string $dateNaissance, array $comptes): ?int
    {
        throw new ImportRefuse(self::REFUS);
    }

    public function creer(EnfantAImporter $enfant, ?Utilisateur $auteur): int
    {
        throw new ImportRefuse(self::REFUS);
    }

    public function rattacher(int $id, array $comptes, ?Utilisateur $auteur): array
    {
        throw new ImportRefuse(self::REFUS);
    }
}
