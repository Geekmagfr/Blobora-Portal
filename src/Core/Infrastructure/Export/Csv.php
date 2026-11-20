<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Export;

/**
 * Écriture CSV pour les tableurs (LibreOffice, Excel) : UTF-8 avec BOM,
 * séparateur réglable (« ; » par défaut, celui qu'attend un tableur français),
 * guillemets doublés, fins de ligne CRLF.
 *
 * Protection contre l'injection de formules : une cellule de texte qui commence
 * par = + - @, une tabulation ou un retour chariot est préfixée d'une apostrophe,
 * pour qu'un tableur ne l'exécute jamais comme une formule.
 */
final class Csv
{
    public const BOM = "\u{FEFF}";

    public const SEPARATEURS = [';', ',', "\t"];

    /** Paramètre du portail et valeurs possibles (réglage => séparateur). */
    public const PARAMETRE = 'export.separateur_csv';

    public const REGLAGES = ['point_virgule' => ';', 'virgule' => ',', 'tabulation' => "\t"];

    /** Écrivain configuré d'après le réglage enregistré (point-virgule par défaut). */
    public static function depuisReglage(string $reglage): self
    {
        return new self(self::REGLAGES[$reglage] ?? ';');
    }

    public function __construct(private readonly string $separateur = ';')
    {
        if (!\in_array($separateur, self::SEPARATEURS, true)) {
            throw new \InvalidArgumentException('Séparateur CSV non pris en charge.');
        }
    }

    /** @param list<string|int|float|null> $cellules */
    public function ligne(array $cellules): string
    {
        return implode($this->separateur, array_map($this->cellule(...), $cellules))."\r\n";
    }

    /** Montant décimal : virgule si le séparateur n'est pas la virgule (tableur français), point sinon. */
    public function montant(?string $valeur): string
    {
        if (null === $valeur || '' === $valeur) {
            return '';
        }

        return ',' === $this->separateur ? $valeur : str_replace('.', ',', $valeur);
    }

    private function cellule(string|int|float|null $valeur): string
    {
        if (null === $valeur) {
            return '';
        }
        if (\is_int($valeur) || \is_float($valeur)) {
            return (string) $valeur;
        }
        if (1 === preg_match('/^[=+\-@\t\r]/', $valeur)) {
            $valeur = "'".$valeur;
        }
        if (1 === preg_match('/["\r\n\t;,]/', $valeur) || str_contains($valeur, $this->separateur)) {
            return '"'.str_replace('"', '""', $valeur).'"';
        }

        return $valeur;
    }
}
