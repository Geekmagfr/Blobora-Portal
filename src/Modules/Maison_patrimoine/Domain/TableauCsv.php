<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Tableau lu d'un fichier CSV ou d'un texte collé depuis un tableur : encodage vérifié (UTF-8,
 * sinon Windows-1252 converti), séparateur deviné parmi « ; », « , » et la tabulation, lignes
 * vides ignorées. Taille et nombre de lignes limités (SPECIFICATION §15).
 */
final readonly class TableauCsv
{
    public const TAILLE_MAX = 300_000;

    public const LIGNES_MAX = 1000;

    public const COLONNES_MAX = 30;

    /** @param list<list<string>> $lignes */
    private function __construct(public array $lignes, public string $separateur)
    {
    }

    /** @throws \InvalidArgumentException vide, trop gros, trop de lignes ou de colonnes */
    public static function lire(string $texte): self
    {
        if (\strlen($texte) > self::TAILLE_MAX) {
            throw new \InvalidArgumentException('taille');
        }
        if (str_starts_with($texte, "\u{FEFF}")) {
            $texte = substr($texte, 3);
        }
        if (!mb_check_encoding($texte, 'UTF-8')) {
            $texte = (string) mb_convert_encoding($texte, 'UTF-8', 'Windows-1252');
        }
        $brutes = preg_split('/\r\n|\r|\n/', $texte) ?: [];
        $brutes = array_values(array_filter($brutes, static fn (string $l): bool => '' !== trim($l, " \t;,")));
        if ([] === $brutes) {
            throw new \InvalidArgumentException('vide');
        }
        if (\count($brutes) > self::LIGNES_MAX) {
            throw new \InvalidArgumentException('lignes');
        }
        $separateur = self::separateur($brutes[0]);
        $lignes = [];
        foreach ($brutes as $brute) {
            $cellules = array_map(static fn (?string $c): string => trim((string) $c), str_getcsv($brute, $separateur, '"', ''));
            if (\count($cellules) > self::COLONNES_MAX) {
                throw new \InvalidArgumentException('colonnes');
            }
            $lignes[] = $cellules;
        }

        return new self($lignes, $separateur);
    }

    public function colonnes(): int
    {
        return max(array_map('count', $this->lignes));
    }

    private static function separateur(string $premiere): string
    {
        $comptes = ["\t" => substr_count($premiere, "\t"), ';' => substr_count($premiere, ';'), ',' => substr_count($premiere, ',')];
        arsort($comptes);

        return 0 === reset($comptes) ? ';' : (string) array_key_first($comptes);
    }
}
