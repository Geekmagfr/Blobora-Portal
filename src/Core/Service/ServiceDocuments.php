<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Document\Document;
use Blobora\Core\Infrastructure\Document\PdfRenderer;

/** Produit des octets de document; le composant appelant décide de leur livraison et durée de vie. */
final readonly class ServiceDocuments
{
    public function __construct(private PdfRenderer $pdf)
    {
    }

    public function pdf(Document $document): string
    {
        return $this->pdf->rendre($document);
    }
}
