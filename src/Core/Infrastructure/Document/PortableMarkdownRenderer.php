<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Document;

use Blobora\Core\Domain\Document\Document;
use Blobora\Core\Domain\Document\DocumentBlock;
use Blobora\Core\Domain\Document\DocumentBlockType;

/**
 * Sérialise le modèle documentaire en source Portable Markdown 0.1.
 * Le noyau ne calcule pas la pagination; elle est laissée au lecteur PMD.
 */
final readonly class PortableMarkdownRenderer
{
    public function rendre(Document $document): string
    {
        $lignes = [
            '%PMD-0.1',
            '%PMD:meta',
            'title: '.self::valeurMeta($document->titre),
            'lang: '.self::valeurMeta($document->langue),
            '%PMD:body',
            '# '.self::texte($document->titre),
            '',
        ];

        foreach ($document->sections as $section) {
            $lignes[] = '## '.self::texte($section->titre);
            $lignes[] = '';
            foreach ($section->blocs as $bloc) {
                $lignes = array_merge($lignes, self::bloc($bloc), ['']);
            }
        }

        while ('' === end($lignes)) {
            array_pop($lignes);
        }

        return implode("\n", $lignes)."\n%PMD:end\n";
    }

    /** @return list<string> */
    private static function bloc(DocumentBlock $bloc): array
    {
        return match ($bloc->type) {
            DocumentBlockType::Paragraph => [self::texte($bloc->text), ''],
            DocumentBlockType::Heading => ['### '.self::texte($bloc->text), ''],
            DocumentBlockType::BulletList => array_merge(array_map(static fn (string $item): string => '- '.self::texte($item), $bloc->items), ['']),
            DocumentBlockType::NumberedList => array_merge(array_map(static fn (string $item, int $index): string => ($index + 1).'. '.self::texte($item), $bloc->items, array_keys($bloc->items)), ['']),
            DocumentBlockType::Table => self::tableau($bloc),
        };
    }

    /** @return list<string> */
    private static function tableau(DocumentBlock $bloc): array
    {
        $ligneEntete = '| '.implode(' | ', array_map(self::texte(...), $bloc->headers)).' |';
        $separateur = '| '.implode(' | ', array_fill(0, count($bloc->headers), '---')).' |';
        $lignes = [$ligneEntete, $separateur];
        foreach ($bloc->rows as $ligne) {
            $lignes[] = '| '.implode(' | ', array_map(self::texte(...), $ligne)).' |';
        }
        $lignes[] = '';

        return $lignes;
    }

    private static function texte(string $texte): string
    {
        $normalise = preg_replace('/\s+/u', ' ', trim($texte));
        $texte = null === $normalise ? trim($texte) : $normalise;
        $echappements = [];
        foreach (['\\', '`', '*', '_', '{', '}', '[', ']', '(', ')', '#', '+', '-', '.', '!', '|', '<', '>', '%', '~', ':', '/', '&'] as $caractere) {
            $echappements[$caractere] = '\\'.$caractere;
        }

        return strtr($texte, $echappements);
    }

    private static function valeurMeta(string $valeur): string
    {
        $normalise = preg_replace('/\s+/u', ' ', trim($valeur));

        return null === $normalise ? trim($valeur) : $normalise;
    }
}
