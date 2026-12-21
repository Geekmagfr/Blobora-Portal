<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain\Plan;

/** Réglages d'un abri à vélos : cotes intérieures, porte, toit, sol et engins à ranger. Longueurs en millimètres. */
final class ParametresAbri
{
    /** Réglage => [valeur proposée, minimum, maximum, décimales, groupe du formulaire]. */
    public const NOMBRES = [
        'largeur' => [3000, 2000, 4500, 0, 'dimensions'],
        'profondeur' => [3000, 2000, 4500, 0, 'dimensions'],
        'porte_largeur' => [2000, 900, 2400, 0, 'dimensions'],
        'porte_hauteur' => [2000, 1800, 2200, 0, 'dimensions'],
        'pente' => [10, 5, 15, 1, 'toit'],
        'substrat' => [60, 50, 120, 0, 'toit'],
        'neige' => [100, 45, 250, 0, 'toit'],
        'plancher' => [300, 270, 400, 0, 'sol'],
        'rampe_pente' => [12.5, 10, 15, 1, 'sol'],
        'fondation' => [560, 400, 1000, 0, 'sol'],
        'engin1_longueur' => [2600, 1000, 4000, 0, 'engin1'],
        'engin1_largeur' => [800, 300, 1500, 0, 'engin1'],
        'engin2_longueur' => [2200, 1000, 4000, 0, 'engin2'],
        'engin2_largeur' => [900, 300, 1500, 0, 'engin2'],
    ];

    /** Réglage => type d'engin proposé. */
    public const ENGINS = ['engin1' => 'velomobile', 'engin2' => 'triporteur'];

    public const TYPES_ENGINS = ['velomobile', 'triporteur', 'biporteur', 'velo', 'aucun'];

    /**
     * @param array<string, float> $nombres
     * @param array<string, string> $engins
     */
    private function __construct(private readonly array $nombres, private readonly array $engins)
    {
    }

    public static function parDefaut(): self
    {
        return new self(array_map(static fn (array $n): float => (float) $n[0], self::NOMBRES), self::ENGINS);
    }

    /**
     * Lit un formulaire ou des réglages enregistrés. Une valeur absente prend celle proposée.
     *
     * @param array<string, mixed> $valeurs
     *
     * @return array{0: self, 1: array<string, 'nombre'|'bornes'|'valeur'>} réglages, erreurs par champ
     */
    public static function lire(array $valeurs): array
    {
        $nombres = $engins = $erreurs = [];
        foreach (self::NOMBRES as $nom => [$defaut, $min, $max, $decimales]) {
            $nombres[$nom] = (float) $defaut;
            if (!isset($valeurs[$nom])) {
                continue;
            }
            $texte = \is_scalar($valeurs[$nom]) ? str_replace([',', ' ', "\u{00A0}", "\u{202F}"], ['.', '', '', ''], trim((string) $valeurs[$nom])) : '';
            if (1 !== preg_match('/^\d{1,5}(\.\d{1,3})?$/D', $texte)) {
                $erreurs[$nom] = 'nombre';
                continue;
            }
            $nombre = round((float) $texte, $decimales);
            if ($nombre < $min || $nombre > $max) {
                $erreurs[$nom] = 'bornes';
                continue;
            }
            $nombres[$nom] = $nombre;
        }
        foreach (self::ENGINS as $nom => $defaut) {
            $engins[$nom] = $defaut;
            if (!isset($valeurs[$nom])) {
                continue;
            }
            if (!\in_array($valeurs[$nom], self::TYPES_ENGINS, true)) {
                $erreurs[$nom] = 'valeur';
                continue;
            }
            $engins[$nom] = $valeurs[$nom];
        }

        return [new self($nombres, $engins), $erreurs];
    }

    public function n(string $nom): float
    {
        return $this->nombres[$nom] ?? throw new \InvalidArgumentException($nom);
    }

    /** @return list<array{type: string, longueur: float, largeur: float}> engins à ranger */
    public function engins(): array
    {
        $liste = [];
        foreach ($this->engins as $nom => $type) {
            if ('aucun' !== $type) {
                $liste[] = ['type' => $type, 'longueur' => $this->nombres[$nom.'_longueur'], 'largeur' => $this->nombres[$nom.'_largeur']];
            }
        }

        return $liste;
    }

    /** @return array<string, float|string> pour l'enregistrement et le formulaire */
    public function valeurs(): array
    {
        return $this->nombres + $this->engins;
    }

    /** Nombre écrit à la française, sans zéro inutile. */
    public static function ecrire(float $nombre, int $decimales = 1): string
    {
        $texte = number_format($nombre, $decimales, ',', '');

        return str_contains($texte, ',') ? rtrim(rtrim($texte, '0'), ',') : $texte;
    }
}
