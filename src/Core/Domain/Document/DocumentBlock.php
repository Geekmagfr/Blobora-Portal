<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Document;

/** Contenu structuré; aucune chaîne HTML ne peut être fournie par un module. */
final readonly class DocumentBlock
{
    /**
     * @param list<string> $items
     * @param list<string> $headers
     * @param list<list<string>> $rows
     */
    private function __construct(
        public DocumentBlockType $type,
        public string $text = '',
        public array $items = [],
        public array $headers = [],
        public array $rows = [],
    ) {
    }

    public static function paragraphe(string $texte): self
    {
        return new self(DocumentBlockType::Paragraph, self::texteValide($texte));
    }

    public static function titre(string $texte): self
    {
        return new self(DocumentBlockType::Heading, self::texteValide($texte));
    }

    /** @param list<string> $elements */
    public static function liste(array $elements, bool $numerotee = false): self
    {
        if ([] === $elements || count($elements) > 100) {
            throw new \InvalidArgumentException('Une liste doit contenir entre 1 et 100 éléments.');
        }
        foreach ($elements as $element) {
            self::texteValide($element);
        }

        return new self($numerotee ? DocumentBlockType::NumberedList : DocumentBlockType::BulletList, items: array_values($elements));
    }

    /**
     * @param list<string> $entetes
     * @param list<list<string>> $lignes
     */
    public static function tableau(array $entetes, array $lignes): self
    {
        if ([] === $entetes || count($entetes) > 20 || count($lignes) > 200) {
            throw new \InvalidArgumentException('Le tableau doit avoir de 1 à 20 colonnes et au plus 200 lignes.');
        }
        foreach ($entetes as $entete) {
            self::texteValide($entete);
        }
        foreach ($lignes as $ligne) {
            if (count($ligne) !== count($entetes)) {
                throw new \InvalidArgumentException('Chaque ligne doit avoir le même nombre de cellules que les entêtes.');
            }
            foreach ($ligne as $cellule) {
                self::texteValide($cellule);
            }
        }

        return new self(DocumentBlockType::Table, headers: array_values($entetes), rows: array_map('array_values', $lignes));
    }

    private static function texteValide(string $texte): string
    {
        if ('' === trim($texte) || mb_strlen($texte) > 20_000) {
            throw new \InvalidArgumentException('Le texte d’un bloc doit contenir de 1 à 20 000 caractères.');
        }

        return $texte;
    }
}
