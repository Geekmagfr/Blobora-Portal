<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Article;

/** Article suivi en quantité (pièce, consommable) : pas d'identité par unité, il ne se prête pas. */
final readonly class Article
{
    public function __construct(
        public int $id,
        public string $code,
        public string $designation,
        public int $categorieId,
        public ?string $marque,
        public ?string $reference,
        public int $uniteId,
        public EtatArticle $etat,
        public ?string $seuilAlerte,
        public ?string $prixUnitaire,
        public ?string $commentaire,
        public int $version,
        public bool $supprime,
        /** @var array<string, mixed> valeurs des champs personnalisés */
        public array $champsPerso = [],
        /** Fiche ajoutée rapidement, complétée par des valeurs par défaut (ADR 0027) */
        public bool $aCompleter = false,
    ) {
    }

    /** Code lisible (« ART-000012 »), dérivé de l'identifiant. */
    public static function codeDe(int $id): string
    {
        return 'ART-'.str_pad((string) $id, 6, '0', \STR_PAD_LEFT);
    }

    /** Sous le seuil (strictement) : « à recommander ». */
    public function aRecommander(string $total): bool
    {
        return null !== $this->seuilAlerte && ReglesArticle::centiemes($total) < ReglesArticle::centiemes($this->seuilAlerte);
    }
}
