<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Document;

final readonly class DocumentSection
{
    /** @param list<DocumentBlock> $blocs */
    public function __construct(public string $titre, public array $blocs)
    {
        if ('' === trim($titre) || mb_strlen($titre) > 200 || [] === $blocs || count($blocs) > 500) {
            throw new \InvalidArgumentException('Une section doit avoir un titre et de 1 à 500 blocs.');
        }
        foreach ($blocs as $bloc) {
            if (!$bloc instanceof DocumentBlock) {
                throw new \InvalidArgumentException('Le contenu d’une section doit être composé de blocs documentaires.');
            }
        }
    }
}
