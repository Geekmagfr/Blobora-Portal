<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Document;

final readonly class Document
{
    /** @param list<DocumentSection> $sections */
    public function __construct(public string $titre, public string $langue, public array $sections)
    {
        if ('' === trim($titre) || mb_strlen($titre) > 200 || !preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/', $langue) || [] === $sections || count($sections) > 100) {
            throw new \InvalidArgumentException('Le document doit avoir un titre, une langue BCP 47 et de 1 à 100 sections.');
        }
        $nombreBlocs = 0;
        $nombreCaracteres = mb_strlen($titre);
        foreach ($sections as $section) {
            if (!$section instanceof DocumentSection) {
                throw new \InvalidArgumentException('Le document doit être composé de sections documentaires.');
            }
            $nombreBlocs += count($section->blocs);
            $nombreCaracteres += mb_strlen($section->titre);
            foreach ($section->blocs as $bloc) {
                $nombreCaracteres += mb_strlen($bloc->text);
                foreach ($bloc->items as $item) {
                    $nombreCaracteres += mb_strlen($item);
                }
                foreach ($bloc->headers as $entete) {
                    $nombreCaracteres += mb_strlen($entete);
                }
                foreach ($bloc->rows as $ligne) {
                    foreach ($ligne as $cellule) {
                        $nombreCaracteres += mb_strlen($cellule);
                    }
                }
            }
        }
        if ($nombreBlocs > 500 || $nombreCaracteres > 500_000) {
            throw new \InvalidArgumentException('Le document dépasse les limites de 500 blocs ou 500 000 caractères.');
        }
    }
}
