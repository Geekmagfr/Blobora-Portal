<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Service;

/**
 * Secrets d'une opération, réunis pour la durée de la requête seulement (catalogue-blobora.md §4.2) :
 * ceux que l'administrateur vient de saisir, complétés par ceux qu'il a choisi de mémoriser.
 * Jamais écrits dans l'état de l'opération, le journal ou les journaux techniques.
 */
final class Secrets
{
    public function __construct(
        public readonly ?string $phraseProjet = null,
        public readonly ?string $cleSsh = null,
        public readonly ?string $phraseSsh = null,
        public readonly ?string $jetonGithub = null,
    ) {
    }

    /** Valeurs saisies d'abord, mémorisées ensuite. */
    public function completer(self $memorises): self
    {
        $choisir = static fn (?string $saisi, ?string $garde): ?string => null !== $saisi && '' !== $saisi ? $saisi : $garde;

        return new self(
            $choisir($this->phraseProjet, $memorises->phraseProjet),
            $choisir($this->cleSsh, $memorises->cleSsh),
            $choisir($this->phraseSsh, $memorises->phraseSsh),
            $choisir($this->jetonGithub, $memorises->jetonGithub),
        );
    }

    public function __debugInfo(): array
    {
        return ['secrets' => 'masqués'];
    }
}
