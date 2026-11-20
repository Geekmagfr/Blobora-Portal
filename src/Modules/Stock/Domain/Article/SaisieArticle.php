<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Article;

/** Fiche article validée par ReglesArticle (les listes sont vérifiées par le service). */
final readonly class SaisieArticle
{
    public function __construct(
        public string $designation,
        public int $categorieId,
        public ?string $marque,
        public ?string $reference,
        public int $uniteId,
        public EtatArticle $etat,
        public ?string $seuilAlerte,
        public ?string $prixUnitaire,
        public ?string $commentaire,
    ) {
    }

    public function texteRecherche(string $code): string
    {
        return mb_strtolower(implode(' ', array_filter([$code, $this->designation, $this->marque, $this->reference])));
    }
}
