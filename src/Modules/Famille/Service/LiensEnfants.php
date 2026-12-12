<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Service;

use Blobora\Core\Domain\Enfant\LiensEnfantsInterface;

/** Ce que les modules actifs rattachent à un enfant (ModuleInterface::liensEnfants(), ADR 0056). */
final class LiensEnfants
{
    /** @param list<LiensEnfantsInterface> $declarations */
    public function __construct(private readonly array $declarations = [])
    {
    }

    /** @return list<array{titre: string, elements: list<array{libelle: string, url: string, detail?: string}>}> */
    public function liens(int $enfantId): array
    {
        $liens = [];
        foreach ($this->declarations as $d) {
            array_push($liens, ...$d->liens($enfantId));
        }

        return $liens;
    }

    /** @return list<string> clés de traduction des utilisations qui empêchent la suppression */
    public function utilisations(int $enfantId): array
    {
        $utilisations = [];
        foreach ($this->declarations as $d) {
            array_push($utilisations, ...$d->utilisations($enfantId));
        }

        return $utilisations;
    }
}
