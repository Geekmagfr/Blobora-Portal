<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Core\Domain\Public\PublicationInterface;

/** Objets du stock publiés en consultation publique, selon leur destination (SPECIFICATION.md §18). */
final class PublicationObjets implements PublicationInterface
{
    public function __construct(private readonly CataloguePublic $catalogue)
    {
    }

    public function code(): string
    {
        return CataloguePublic::PUBLICATION;
    }

    public function libelle(): string
    {
        return 'stock.public.publication';
    }

    public function libelleChoix(): string
    {
        return 'stock.public.destinations_publiees';
    }

    public function choix(): array
    {
        return $this->catalogue->destinationsProposees();
    }

    public function choixParDefaut(): array
    {
        return CataloguePublic::DESTINATIONS_PAR_DEFAUT;
    }

    public function nombrePublie(array $choix): int
    {
        return $this->catalogue->nombrePour($choix);
    }

    public function routeListe(): string
    {
        return 'stock.public.objets';
    }
}
