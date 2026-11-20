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
        /** @var array<string, mixed> valeurs des champs personnalisés, validées par le noyau */
        public array $champsPerso = [],
        /** Valeurs textuelles des champs personnalisés, ajoutées à la recherche. */
        public string $texteChamps = '',
    ) {
    }

    /** @param array<string, mixed> $valeurs */
    public function avecChamps(array $valeurs, string $texte): self
    {
        return new self($this->designation, $this->categorieId, $this->marque, $this->reference, $this->uniteId, $this->etat, $this->seuilAlerte, $this->prixUnitaire, $this->commentaire, $valeurs, $texte);
    }

    public function texteRecherche(string $code): string
    {
        return mb_strtolower(implode(' ', array_filter([$code, $this->designation, $this->marque, $this->reference, $this->texteChamps])));
    }
}
